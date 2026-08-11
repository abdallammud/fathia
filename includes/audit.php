<?php
/**
 * Activity log — the audit trail.
 * ---------------------------------------------------------------------------
 * Written on every state-changing action AND on every denied attempt
 * (outcome = 'denied'), so the log answers both "who changed this?" and
 * "who tried to do something they are not allowed to?".
 *
 * Logging must never break the action it is recording: every write is wrapped
 * in a try/catch and failures are swallowed.
 */

require_once __DIR__ . '/utilities.php';

/** The caller's IP, honouring a single proxy hop. */
function client_ip(): string
{
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($forwarded !== '') {
        $first = trim(explode(',', $forwarded)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/**
 * Write one audit row.
 *
 *   audit_log($conn, 'Deleted customer "Amina"', [
 *       'permission' => 'customers.delete',
 *       'entity'     => 'customer',
 *       'entity_id'  => 12,
 *       'outcome'    => 'success',   // success | denied | failed
 *   ]);
 */
function audit_log(mysqli $conn, string $description, array $opts = []): void
{
    $userId    = $opts['user_id'] ?? ($_SESSION['user']['id'] ?? null);
    $userId    = $userId !== null ? (int) $userId : null;
    $permission = $opts['permission'] ?? null;
    $entity     = $opts['entity'] ?? null;
    $entityId   = isset($opts['entity_id']) && $opts['entity_id'] !== null ? (int) $opts['entity_id'] : null;
    $outcome    = $opts['outcome'] ?? 'success';
    $ip         = client_ip();
    $agent      = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $description = substr($description, 0, 255);

    try {
        $stmt = mysqli_prepare($conn,
            'INSERT INTO activity_log (user_id, permission, entity, entity_id, description, outcome, ip, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ississss',
            $userId, $permission, $entity, $entityId, $description, $outcome, $ip, $agent);
        mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
        // Auditing is best-effort — never surface a logging failure to the user.
    }
}

/**
 * Filtered page of log entries. Filters: user_id, outcome, entity, q, from, to.
 * Returns [rows, total].
 */
function audit_list(mysqli $conn, array $filters = [], int $limit = 50, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if (!empty($filters['user_id'])) {
        $where[] = 'l.user_id = ?';
        $args[]  = (int) $filters['user_id'];
        $types  .= 'i';
    }
    if (!empty($filters['outcome'])) {
        $where[] = 'l.outcome = ?';
        $args[]  = $filters['outcome'];
        $types  .= 's';
    }
    if (!empty($filters['entity'])) {
        $where[] = 'l.entity = ?';
        $args[]  = $filters['entity'];
        $types  .= 's';
    }
    if (!empty($filters['q'])) {
        $where[] = '(l.description LIKE ? OR l.permission LIKE ?)';
        $like    = '%' . $filters['q'] . '%';
        array_push($args, $like, $like);
        $types  .= 'ss';
    }
    if (!empty($filters['from'])) {
        $where[] = 'l.created_at >= ?';
        $args[]  = $filters['from'] . ' 00:00:00';
        $types  .= 's';
    }
    if (!empty($filters['to'])) {
        $where[] = 'l.created_at <= ?';
        $args[]  = $filters['to'] . ' 23:59:59';
        $types  .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM activity_log l $clause");
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];

    $sql = "SELECT l.*, u.name AS user_name
              FROM activity_log l LEFT JOIN users u ON u.id = l.user_id
              $clause ORDER BY l.id DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types . 'ii', ...array_merge($args, [$limit, $offset]));
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, $total];
}

/**
 * Latest entries for ONE user — what the user detail screen shows.
 *
 * `user_id` is the ACTOR: who did the thing, not who it was done to. So this
 * returns what this person did, which is what "their activity" means. An
 * administrator editing someone else's account writes a row against the
 * administrator, with the other user in `entity_id` — those belong on the
 * administrator's screen, and they stay there.
 *
 * The filter is a plain equality on an indexed column with no join, precisely
 * so nothing else can widen it: there is no shared scope here that another
 * screen could have loosened, and audit_list() (which does take filters) is
 * never used for this.
 *
 * A missing or zero id returns nothing rather than everything — a screen that
 * lost its id must show an empty list, never somebody else's history.
 *
 * Ordered by `created_at`, with `id` breaking ties: the two normally agree, but
 * `created_at` is what the column on screen shows, and a list must be ordered
 * by the field it is displaying.
 */
function audit_for_user(mysqli $conn, int $userId, int $limit = 15): array
{
    if ($userId <= 0) return [];

    $stmt = mysqli_prepare($conn,
        'SELECT * FROM activity_log
          WHERE user_id = ?
          ORDER BY created_at DESC, id DESC
          LIMIT ?');
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $limit);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** Distinct entity names present in the log — powers the filter dropdown. */
function audit_entities(mysqli $conn): array
{
    $res  = mysqli_query($conn, 'SELECT DISTINCT entity FROM activity_log WHERE entity IS NOT NULL ORDER BY entity');
    $out  = [];
    foreach (mysqli_fetch_all($res, MYSQLI_ASSOC) as $r) $out[] = $r['entity'];
    return $out;
}

/** Badge class for an audit outcome. */
function audit_outcome_badge(string $outcome): string
{
    $map = ['success' => 'badge-success', 'denied' => 'badge-danger', 'failed' => 'badge-warning'];
    $cls = $map[$outcome] ?? 'badge-muted';
    return '<span class="badge ' . $cls . '">' . e(ucfirst($outcome)) . '</span>';
}
