<?php
/**
 * Settings module — backend.
 * ---------------------------------------------------------------------------
 * The `settings` table is a plain key/value store. This file is what makes it
 * a managed screen: setting_definitions() is the REGISTRY that says which keys
 * exist, what each one is called, how it is edited and how it is validated.
 *
 * That registry is the whitelist. The save action writes a key only when the
 * registry knows it, so a hand-crafted POST cannot invent rows or reach the
 * internal ones — `permissions_version` lives in the same table and must never
 * be editable from a form.
 *
 * Adding a setting = one entry in the registry (it appears on the screen with
 * validation) + a setting($conn, 'key', default) call wherever it is consumed.
 * Nothing else to wire.
 *
 * Reading is unchanged and stays in utilities.php: setting($conn, $key, $def).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * The registry
 * ====================================================================== */

/**
 * Every managed setting, grouped into the sections the screen renders as
 * cards. Field options:
 *   type       text | email | tel | url | textarea | number
 *   default    what setting() falls back to when the row is blank/missing
 *   required   refuse to save it empty
 *   width      'half' (default, 2-up grid) | 'full'
 *   maxlength  hard cap, enforced client- and server-side
 *   uppercase  force upper case on save (document prefixes)
 *   pattern    PCRE the value must match when non-empty
 *   min/max    numeric bounds (type=number)
 *
 * The forms carry NO explanatory text under a field — label, input, and that is
 * all. `placeholder` is the only thing left to suggest what belongs in one.
 */
function setting_definitions(): array
{
    return [
        'organization' => [
            'slug'  => '',                 // the landing tab: /settings
            'label' => 'Organization',
            'hint'  => 'Who the quotations, invoices and receipts come from. These details print on every document letterhead.',
            'icon'  => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01M9 17h.01M15 17h.01"/>',
            'fields' => [
                'company_name' => [
                    'label' => 'Organization name', 'type' => 'text', 'required' => true,
                    'default' => APP_NAME, 'maxlength' => 120,
                    'placeholder' => 'Fathia Events',
                ],
                'company_email' => [
                    'label' => 'Email address', 'type' => 'email', 'maxlength' => 160,
                    'placeholder' => 'info@fathiaevents.com',
                ],
                'company_phone' => [
                    'label' => 'Phone number', 'type' => 'tel', 'maxlength' => 40,
                    'placeholder' => '+254 700 000 000',
                ],
                'company_website' => [
                    'label' => 'Website', 'type' => 'url', 'maxlength' => 120,
                    'placeholder' => 'www.fathiaevents.com',
                ],
                'company_address' => [
                    'label' => 'Postal / physical address', 'type' => 'textarea', 'width' => 'full',
                    'maxlength' => 255, 'rows' => 2,
                    'placeholder' => 'P.O. Box 000 — 00100, Nairobi',
                ],
            ],
        ],

        'tax' => [
            'slug'  => 'tax',              // /settings/tax
            'label' => 'Tax & currency',
            'hint'  => 'The default tax applied to a new quotation or invoice, and how money is displayed everywhere in the system.',
            'icon'  => '<path d="M9 14l6-6M9.5 8.5h.01M14.5 15.5h.01M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/>',
            'fields' => [
                'tax_label' => [
                    'label' => 'Tax name', 'type' => 'text', 'required' => true,
                    'default' => 'VAT', 'maxlength' => 20, 'placeholder' => 'VAT',
                ],
                'tax_rate' => [
                    'label' => 'Default tax rate (%)', 'type' => 'number', 'required' => true,
                    'default' => (string) DEFAULT_TAX_RATE, 'min' => 0, 'max' => 100, 'step' => '0.01',
                ],
                'tax_number' => [
                    'label' => 'Tax registration number', 'type' => 'text', 'maxlength' => 40,
                    'placeholder' => 'e.g. P051234567X',
                ],
                'currency' => [
                    'label' => 'Currency symbol', 'type' => 'text', 'required' => true,
                    'default' => CURRENCY, 'maxlength' => 8, 'placeholder' => '$',
                ],
                'currency_code' => [
                    'label' => 'Currency code', 'type' => 'text', 'required' => true,
                    'default' => CURRENCY_CODE, 'maxlength' => 3, 'uppercase' => true,
                    'pattern' => '/^[A-Za-z]{3}$/', 'placeholder' => 'USD',
                ],
            ],
        ],

        'documents' => [
            'slug'  => 'documents',        // /settings/documents
            'label' => 'Documents & numbering',
            'hint'  => 'How documents are numbered and what they say by default. Numbering restarts each year: prefix, year, then a four-digit sequence.',
            'icon'  => '<path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>',
            'fields' => [
                'quote_prefix' => [
                    'label' => 'Quotation prefix', 'type' => 'text', 'required' => true,
                    'default' => 'QUO', 'maxlength' => 8, 'uppercase' => true,
                    'pattern' => '/^[A-Za-z0-9]{1,8}$/', 'placeholder' => 'QUO',
                ],
                'invoice_prefix' => [
                    'label' => 'Invoice prefix', 'type' => 'text', 'required' => true,
                    'default' => 'INV', 'maxlength' => 8, 'uppercase' => true,
                    'pattern' => '/^[A-Za-z0-9]{1,8}$/', 'placeholder' => 'INV',
                ],
                'payment_prefix' => [
                    'label' => 'Receipt prefix', 'type' => 'text', 'required' => true,
                    'default' => 'PAY', 'maxlength' => 8, 'uppercase' => true,
                    'pattern' => '/^[A-Za-z0-9]{1,8}$/', 'placeholder' => 'PAY',
                ],
                'expense_prefix' => [
                    'label' => 'Expense voucher prefix', 'type' => 'text', 'required' => true,
                    'default' => 'EXP', 'maxlength' => 8, 'uppercase' => true,
                    'pattern' => '/^[A-Za-z0-9]{1,8}$/', 'placeholder' => 'EXP',
                ],
                'quote_validity_days' => [
                    'label' => 'Quotation valid for (days)', 'type' => 'number',
                    'default' => '30', 'min' => 0, 'max' => 365, 'step' => '1',
                ],
                'invoice_due_days' => [
                    'label' => 'Invoice payment terms (days)', 'type' => 'number',
                    'default' => '14', 'min' => 0, 'max' => 365, 'step' => '1',
                ],
                'quote_terms' => [
                    'label' => 'Default quotation notes & terms', 'type' => 'textarea', 'width' => 'full',
                    'maxlength' => 2000, 'rows' => 4,
                    'placeholder' => "Prices are valid for 30 days.\n50% deposit required to confirm the booking.",
                ],
                'invoice_terms' => [
                    'label' => 'Default invoice notes & terms', 'type' => 'textarea', 'width' => 'full',
                    'maxlength' => 2000, 'rows' => 4,
                    'placeholder' => "Payment due within 14 days.\nBank: … · Account: …",
                ],
                'document_footer' => [
                    'label' => 'Document footer line', 'type' => 'text', 'width' => 'full',
                    'maxlength' => 160,
                    'placeholder' => 'Thank you for your business.',
                ],
            ],
        ],
    ];
}

/** Flat map of every managed key => its field definition. */
function setting_fields(): array
{
    $fields = [];
    foreach (setting_definitions() as $section) {
        foreach ($section['fields'] as $key => $field) $fields[$key] = $field;
    }
    return $fields;
}

/** One section's fields, or [] for an unknown section. */
function setting_section_fields(string $section): array
{
    return setting_definitions()[$section]['fields'] ?? [];
}

/* =========================================================================
 * The tabs
 * ----------------------------------------------------------------------
 * Settings is not one long form. Each tab is its own route and its own save,
 * so pressing Save on Tax cannot touch a document prefix, and a validation
 * error on one tab does not hold the others hostage.
 *
 * Two kinds of tab:
 *   'fields' — a section of the registry above, rendered by
 *              includes/layout/settingSection.php and saved by the `save`
 *              action, which is told which section it is writing.
 *   'list'   — a managed LOOKUP TABLE, not key/value settings at all: rows
 *              with their own add/edit/delete backend. Payment methods is the
 *              first; expense accounts will be the second, and adding it is a
 *              row here plus a view and a backend, with nothing else to touch.
 *
 * `perm` is the permission needed to SEE the tab, or null when `settings.view`
 * — which the route guard has already asserted — is enough. A list tab can sit
 * on a permission of its own: the expense chart of accounts belongs to whoever
 * runs the expenses side, not to whoever sets the tax rate.
 *
 * Routing falls out of resolve_view(): /settings/tax looks for
 * settings/settingTax.php, /settings/methods for settings/settingMethods.php,
 * and bare /settings lands on settingPage.php.
 * ====================================================================== */
function setting_tabs(): array
{
    $tabs = [];

    foreach (setting_definitions() as $key => $section) {
        $tabs[] = [
            'slug'    => (string) ($section['slug'] ?? $key),
            'label'   => $section['label'],
            'kind'    => 'fields',
            'section' => $key,
            'perm'    => null,
        ];
    }

    $tabs[] = [
        'slug'    => 'methods',
        'label'   => 'Payment methods',
        'kind'    => 'list',
        'section' => null,
        'perm'    => null,
    ];

    // The reasons money goes out — Rent, Internet, Electricity, Transport. A
    // list tab like Payment methods, but on its own permission: an Accountant
    // keeps the chart of accounts without being let into the tax rate or the
    // company letterhead. app_modules() lets that permission open the route.
    $tabs[] = [
        'slug'    => 'accounts',
        'label'   => 'Expense accounts',
        'kind'    => 'list',
        'section' => null,
        'perm'    => 'expenses.manage_accounts',
    ];

    // Drop the tabs this user cannot open, so the strip never offers a 403.
    // A null `perm` means the tab rides on `settings.view` — which is not a
    // given here, since a tab with a permission of its own can be the only
    // reason this user is on the Settings screen at all.
    return array_values(array_filter($tabs, fn($t) => can($t['perm'] ?? 'settings.view')));
}

/* =========================================================================
 * Data access
 * ====================================================================== */

/**
 * Current value of every managed key, falling back to the registry default.
 * Read straight from the table rather than through setting()'s per-request
 * cache, so the form always shows what is actually stored.
 */
function setting_values(mysqli $conn): array
{
    $stored = [];
    try {
        $res = mysqli_query($conn, 'SELECT `key`, `value` FROM settings');
        while ($row = mysqli_fetch_assoc($res)) $stored[$row['key']] = $row['value'];
    } catch (mysqli_sql_exception $e) {
        // Half-migrated database — every field falls back to its default.
    }

    $values = [];
    foreach (setting_fields() as $key => $field) {
        $value = $stored[$key] ?? null;
        $values[$key] = ($value === null || $value === '') ? (string) ($field['default'] ?? '') : (string) $value;
    }
    return $values;
}

/** Write one key. Only ever called with a key the registry knows. */
function setting_put(mysqli $conn, string $key, string $value, ?int $userId): void
{
    $stmt = mysqli_prepare($conn,
        'INSERT INTO settings (`key`, `value`, `updated_by`) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_by` = VALUES(`updated_by`)');
    mysqli_stmt_bind_param($stmt, 'ssi', $key, $value, $userId);
    mysqli_stmt_execute($stmt);
}

/**
 * Who last changed a managed setting, and when: ['name' => …, 'updated_at' => …]
 * or null when nothing has been saved from the screen yet.
 */
function setting_last_change(mysqli $conn): ?array
{
    $keys = array_keys(setting_fields());
    if (!$keys) return null;

    $in    = implode(',', array_fill(0, count($keys), '?'));
    $stmt  = mysqli_prepare($conn,
        "SELECT s.updated_at, u.name
           FROM settings s LEFT JOIN users u ON u.id = s.updated_by
          WHERE s.`key` IN ($in) AND s.updated_by IS NOT NULL
          ORDER BY s.updated_at DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, str_repeat('s', count($keys)), ...$keys);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/* =========================================================================
 * Derived values — what the rest of the app asks for
 * ----------------------------------------------------------------------
 * Settings are read anywhere with setting($conn, 'key', $default). These two
 * are the exceptions worth naming, because more than one screen needs the same
 * combination and they must not drift apart: the quotation PDF and the
 * printable HTML view have to produce the identical letterhead.
 * ====================================================================== */

/**
 * The document letterhead: who this quotation/invoice/receipt is from.
 * Falls back to the app name so nothing ever goes out unbranded; every other
 * line comes back '' when unset and is simply skipped by the caller.
 *
 * `tax_number` arrives already labelled — "VAT No: P051234567X" — because the
 * label is itself a setting and every caller only ever prints the line.
 */
function company_details(mysqli $conn): array
{
    $taxNumber = trim((string) setting($conn, 'tax_number', ''));

    return [
        'name'       => setting($conn, 'company_name', APP_NAME),
        'email'      => setting($conn, 'company_email', ''),
        'phone'      => setting($conn, 'company_phone', ''),
        'website'    => setting($conn, 'company_website', ''),
        'address'    => setting($conn, 'company_address', ''),
        'tax_number' => $taxNumber === ''
            ? ''
            : setting($conn, 'tax_label', 'VAT') . ' No: ' . $taxNumber,
    ];
}

/**
 * The line printed along the bottom of every page: the `document_footer`
 * setting when there is one, otherwise the organization name and the document
 * number — which is what a page torn off a stapled quotation needs to carry.
 */
function document_footer_note(mysqli $conn, string $company, string $documentNo): string
{
    $custom = trim((string) setting($conn, 'document_footer', ''));

    return $custom !== '' ? $custom : $company . ' · ' . $documentNo;
}

/* =========================================================================
 * Previews
 * ----------------------------------------------------------------------
 * "What will this actually look like on a document?" — answered on the screen
 * itself so nobody has to save and go and print something to find out.
 * assets/js/settings.js repeats these three rules as you type; keep the two in
 * step, and keep them reading from $values rather than the stored settings,
 * because the point is to preview what has NOT been saved yet.
 * ====================================================================== */

/** Money the way money() would render it: "$1,234.50" / "KSh 1,234.50". */
function setting_preview_money(array $values, float $amount = 1234.5): string
{
    $symbol = $values['currency'] ?? CURRENCY;
    $gap    = ($symbol !== '' && ctype_alpha(substr($symbol, -1))) ? ' ' : '';

    return $symbol . $gap . number_format($amount, 2);
}

/** The tax line on a document: "VAT 16%". */
function setting_preview_tax(array $values): string
{
    $rate = rtrim(rtrim(number_format((float) ($values['tax_rate'] ?? 0), 2), '0'), '.');

    return trim(($values['tax_label'] ?? 'VAT') . ' ' . $rate . '%');
}

/** The three document numbers, as doc_number() builds them. */
function setting_preview_numbers(array $values): string
{
    return implode(' · ', [
        doc_number($values['quote_prefix']   ?? 'QUO', 1),
        doc_number($values['invoice_prefix'] ?? 'INV', 1),
        doc_number($values['payment_prefix'] ?? 'PAY', 1),
        doc_number($values['expense_prefix'] ?? 'EXP', 1),
    ]);
}

/* =========================================================================
 * Normalisation & validation
 * ====================================================================== */

/**
 * Tidy one submitted value into what should be stored: trimmed, upper-cased
 * where the field asks for it, numbers normalised so 16.00 stores as "16".
 *
 * Deliberately does NOT truncate an over-long value: silently cutting "DOLLAR"
 * down to "DOL" would slip past the pattern check below and store something
 * nobody typed. Length is a validation failure, not something to paper over.
 */
function setting_normalise(string $key, string $value, array $field): string
{
    $value = trim($value);
    if ($value === '') return '';

    if (!empty($field['uppercase'])) $value = strtoupper($value);

    if (($field['type'] ?? 'text') === 'number' && is_numeric($value)) {
        $value = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        if ($value === '' || $value === '-') $value = '0';
    }

    return $value;
}

/**
 * Validate a submission. Returns [key => error message].
 *
 * $fields is the set being saved — ONE tab's section, not the whole registry.
 * Validating everything would fail on a required field that simply is not on
 * the form being submitted.
 */
function setting_validate(array $data, array $fields): array
{
    $errors = [];

    foreach ($fields as $key => $field) {
        $value = $data[$key] ?? '';
        $label = $field['label'];

        if ($value === '') {
            if (!empty($field['required'])) $errors[$key] = $label . ' is required.';
            continue;                       // optional + empty: nothing else to check
        }

        $max = (int) ($field['maxlength'] ?? 0);
        if ($max > 0 && mb_strlen($value) > $max) {
            $errors[$key] = $label . ' cannot be longer than ' . $max . ' characters.';
            continue;
        }

        switch ($field['type'] ?? 'text') {
            case 'email':
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$key] = 'Enter a valid email address.';
                }
                break;

            case 'number':
                if (!is_numeric($value)) {
                    $errors[$key] = $label . ' must be a number.';
                } elseif (isset($field['min']) && (float) $value < (float) $field['min']) {
                    $errors[$key] = $label . ' cannot be less than ' . $field['min'] . '.';
                } elseif (isset($field['max']) && (float) $value > (float) $field['max']) {
                    $errors[$key] = $label . ' cannot be more than ' . $field['max'] . '.';
                }
                break;
        }

        if (!isset($errors[$key]) && !empty($field['pattern']) && !preg_match($field['pattern'], $value)) {
            $errors[$key] = $label . ' is not in the expected format.';
        }
    }

    return $errors;
}

/* =========================================================================
 * Action router  (only executes on direct POST requests)
 * ====================================================================== */

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)
    && $_SERVER['REQUEST_METHOD'] === 'POST') {

    require_login_json();

    if (!csrf_verify(input('csrf'))) {
        json_response(['ok' => false, 'message' => 'Your session expired. Please refresh and try again.'], 419);
    }

    switch (input('action')) {

        case 'save':
            guard('settings.update');

            // WHICH TAB is saving. Each tab posts only its own section, so the
            // save has to be scoped to it: reading the whole registry off a
            // request that carried three fields would blank every key the form
            // did not contain. The section name is checked against the registry
            // — an unknown one is refused rather than silently saving nothing.
            $section = input('section');
            $fields  = setting_section_fields($section);
            if (!$fields) {
                json_response(['ok' => false, 'message' => 'Unknown settings section.'], 400);
            }

            // Only registry keys are ever read off the request — that is what
            // keeps internal rows like permissions_version out of reach.
            $current = setting_values($conn);
            $data    = [];
            foreach ($fields as $key => $field) {
                $data[$key] = setting_normalise($key, (string) input($key), $field);
            }

            $errors = setting_validate($data, $fields);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $me      = auth_id();
            $changed = [];
            foreach ($data as $key => $value) {
                if ($value === ($current[$key] ?? '')) continue;   // nothing to write
                setting_put($conn, $key, $value, $me);
                $changed[] = $fields[$key]['label'];
            }

            if (!$changed) {
                json_response(['ok' => true, 'message' => 'Nothing to save — no settings were changed.', 'reload' => false]);
            }

            audit_log($conn, 'Updated settings: ' . implode(', ', $changed), [
                'permission' => 'settings.update', 'entity' => 'settings',
            ]);

            json_response([
                'ok'      => true,
                'message' => count($changed) === 1
                    ? 'Setting saved.'
                    : count($changed) . ' settings saved.',
            ]);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
