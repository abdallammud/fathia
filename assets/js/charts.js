/* =============================================================================
   Fathia Events — charts (Chart.js)

   DECLARATIVE, like every other widget in the app. A view never writes a line
   of JavaScript: it prints a canvas with the spec as JSON beside it, and this
   file draws it.

       <canvas data-chart id="revenueChart"></canvas>
       <script type="application/json" data-chart-for="revenueChart">
           {"type":"bar","labels":[…],"datasets":[…],"money":true}
       </script>

   (chart_canvas() in includes/utilities.php prints exactly that pair, so in
   practice a page just calls the helper.)

   Spec keys beyond Chart.js's own:
       money     format values as currency in ticks and tooltips
       stacked   stack the value axis
       horizontal  bar charts run left-to-right instead of bottom-up
       hideLegend  drop the legend (a single series does not need one)

   Colours come from the brand palette below, in a fixed order, so the same
   series is the same colour on every screen it appears on.
   ========================================================================== */
(function ($) {
    'use strict';

    if (typeof Chart === 'undefined') return;

    // The categorical palette: brand purple first, then the semantic colours
    // the badges and KPI tiles already use, so a chart never introduces a hue
    // the rest of the page does not have.
    var PALETTE = ['#51105E', '#A9519C', '#2B6CB0', '#1F9D55', '#C77700', '#C0341D',
                   '#4C51BF', '#7E2A86', '#6B6570', '#C79ED8'];

    var INK = '#262329', MUTED = '#A6A7A7', GRID = '#F1E4F5';

    Chart.defaults.font.family = 'Poppins, ui-sans-serif, system-ui, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = MUTED;
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.boxWidth = 8;
    Chart.defaults.plugins.legend.labels.padding = 16;
    Chart.defaults.maintainAspectRatio = false;

    /**
     * The currency prefix, matching PHP's money(): a symbol made of letters
     * takes a space ("KSh 1,234.50"), a sign like $ sits flush, and a negative
     * carries its minus OUTSIDE the symbol ("-$153.40").
     */
    function prefix(n) {
        var symbol = (window.APP && window.APP.currency) || '$',
            gap = /[A-Za-z]$/.test(symbol) ? ' ' : '';
        return (n < 0 ? '-' : '') + symbol + gap;
    }

    /** Currency formatting that matches PHP's money(). */
    function money(value) {
        var n = Number(value || 0);
        return prefix(n) + Math.abs(n).toLocaleString(undefined, {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
    }

    /** Compact axis ticks: 12500 -> $12.5k. Full figures stay in the tooltip. */
    function shortMoney(value) {
        var n = Number(value || 0), abs = Math.abs(n), p = prefix(n);
        if (abs >= 1e6) return p + (abs / 1e6).toFixed(1).replace(/\.0$/, '') + 'm';
        if (abs >= 1e3) return p + (abs / 1e3).toFixed(1).replace(/\.0$/, '') + 'k';
        return p + abs.toLocaleString();
    }

    /** Give a dataset its colours if the spec did not name any. */
    function paint(dataset, index, type) {
        var perPoint = type === 'doughnut' || type === 'pie' || dataset.colorPerPoint;

        if (perPoint) {
            if (!dataset.backgroundColor) {
                dataset.backgroundColor = (dataset.data || []).map(function (_, i) {
                    return PALETTE[i % PALETTE.length];
                });
            }
            if (!dataset.borderColor) dataset.borderColor = '#fff';
            if (dataset.borderWidth === undefined) dataset.borderWidth = 2;
            return dataset;
        }

        var colour = dataset.color || PALETTE[index % PALETTE.length];
        if (!dataset.borderColor) dataset.borderColor = colour;

        if (!dataset.backgroundColor) {
            if (type === 'line' || dataset.type === 'line') {
                // A soft wash under the line rather than a solid block, so two
                // overlapping series stay readable.
                dataset.backgroundColor = colour + '22';
            } else {
                dataset.backgroundColor = colour;
            }
        }
        if (type === 'line' || dataset.type === 'line') {
            if (dataset.tension === undefined) dataset.tension = 0.35;
            if (dataset.pointRadius === undefined) dataset.pointRadius = 3;
            if (dataset.pointHoverRadius === undefined) dataset.pointHoverRadius = 5;
            if (dataset.pointBackgroundColor === undefined) dataset.pointBackgroundColor = colour;
            if (dataset.borderWidth === undefined) dataset.borderWidth = 2;
        }
        if (type === 'bar' || dataset.type === 'bar') {
            if (dataset.borderRadius === undefined) dataset.borderRadius = 6;
            if (dataset.maxBarThickness === undefined) dataset.maxBarThickness = 42;
            if (dataset.borderWidth === undefined) dataset.borderWidth = 0;
        }
        return dataset;
    }

    function build(canvas, spec) {
        var type = spec.type || 'bar',
            isRound = type === 'doughnut' || type === 'pie',
            datasets = (spec.datasets || []).map(function (d, i) { return paint(d, i, type); });

        var options = {
            responsive: true,
            interaction: { mode: isRound ? 'nearest' : 'index', intersect: isRound },
            indexAxis: spec.horizontal ? 'y' : 'x',
            plugins: {
                legend: {
                    display: spec.hideLegend ? false : (isRound || datasets.length > 1),
                    position: isRound ? 'right' : 'top',
                    align: isRound ? 'center' : 'end'
                },
                tooltip: {
                    backgroundColor: INK,
                    padding: 10,
                    cornerRadius: 8,
                    titleFont: { weight: '600' },
                    displayColors: true,
                    boxWidth: 8,
                    boxHeight: 8,
                    usePointStyle: true,
                    callbacks: {
                        label: function (ctx) {
                            var raw = isRound ? ctx.parsed : ctx.parsed[spec.horizontal ? 'x' : 'y'],
                                name = isRound ? ctx.label : (ctx.dataset.label || '');
                            var text = spec.money ? money(raw) : Number(raw).toLocaleString();
                            return name ? name + ': ' + text : text;
                        }
                    }
                }
            }
        };

        if (isRound) {
            options.cutout = type === 'doughnut' ? '62%' : 0;
        } else {
            var valueAxis = {
                stacked: !!spec.stacked,
                beginAtZero: true,
                border: { display: false },
                grid: { color: GRID, drawTicks: false },
                ticks: {
                    padding: 8,
                    callback: function (v) { return spec.money ? shortMoney(v) : Number(v).toLocaleString(); }
                }
            };
            var labelAxis = {
                stacked: !!spec.stacked,
                border: { display: false },
                grid: { display: false },
                ticks: { padding: 6, autoSkip: true, maxRotation: 0 }
            };
            options.scales = spec.horizontal
                ? { x: valueAxis, y: labelAxis }
                : { x: labelAxis, y: valueAxis };
        }

        return new Chart(canvas.getContext('2d'), {
            type: type,
            data: { labels: spec.labels || [], datasets: datasets },
            options: options
        });
    }

    /** Draw every [data-chart] under $root that has not been drawn yet. */
    window.initCharts = function (root) {
        $(root || document).find('canvas[data-chart]').each(function () {
            if (this._chart) return;
            var id = this.id,
                $spec = id ? $('script[data-chart-for="' + id + '"]') : $();
            if (!$spec.length) return;

            var spec;
            try { spec = JSON.parse($spec.text()); }
            catch (err) { return; }

            // Nothing to draw is not an error: the card says so in markup and
            // the canvas simply stays blank.
            if (!spec.datasets || !spec.datasets.length) return;
            this._chart = build(this, spec);
        });
    };

    $(function () { window.initCharts(document); });

})(jQuery);
