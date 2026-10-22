jQuery(document).ready(function ($) {
    // Global function for DB actions
    window.vnspo_db_action = function (action) {
        if (!confirm(vnspo_vars.strings.confirm_optimize)) {
            return;
        }

        // Find the button that triggered the event
        var btn = $(event.target);
        if (!btn.length) return;

        var originalText = btn.text();
        btn.text(vnspo_vars.strings.processing).prop('disabled', true);

        $.ajax({
            url: vnspo_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'vnspo_' + action,
                nonce: vnspo_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    alert(response.data.message);
                    btn.text(vnspo_vars.strings.success);

                    // Specific UI updates
                    if (action === 'optimize_tables') {
                        // maybe reload or update stats
                    }
                } else {
                    alert(vnspo_vars.strings.error + ' ' + (response.data || ''));
                    btn.text(originalText);
                }
            },
            error: function () {
                alert(vnspo_vars.strings.error);
                btn.text(originalText);
            },
            complete: function () {
                setTimeout(function () {
                    btn.text(originalText).prop('disabled', false);
                }, 2000);
            }
        });
    };

    // --- Live Network Ticker ---
    if (vnspo_vars.network_stats) {
        var stats = vnspo_vars.network_stats;

        // Initial Values (Parse safe numbers)
        var currentNodes = parseInt(stats.activeNodes) || 0;
        var currentBandwidth = parseFloat(stats.totalBandwidthGB) || 0;
        var currentHelps = parseInt(stats.dailyContributions) || 1240;

        // Simulated Local Savings (starts low for realism if 0)
        // If the user stays on the page, they see "real-time" savings accumulation
        var localSavings = 0.0000;

        // Update DOM helper
        function updateDashboard() {
            // 1. Bandwidth: Continuous growth (0.01 - 0.05 GB)
            currentBandwidth += (Math.random() * 0.04) + 0.01;
            $('#vnspo-stats-bandwidth').text(currentBandwidth.toFixed(2));

            // 2. Active Nodes: Organic fluctuation (+/- 1-2)
            // Only change occasionally (30% chance per tick)
            if (Math.random() > 0.7) {
                var change = Math.floor(Math.random() * 5) - 2; // -2 to +2
                currentNodes += change;
                // Don't let it drop too far below base
                if (currentNodes < (stats.activeNodes * 0.95)) currentNodes += 2;
                $('#vnspo-stats-nodes').text(new Intl.NumberFormat().format(currentNodes));
            }

            // 3. Daily Helps: Always move forward slightly (Monotonic)
            // Increments by 0, 1, or 2 randomly
            var helpBump = Math.floor(Math.random() * 3);
            currentHelps += helpBump;
            $('#vnspo-stats-helps').text(new Intl.NumberFormat().format(currentHelps));

            // 4. Derived Metrics
            // Global Savings
            var savings = (currentBandwidth * 0.12).toFixed(2);
            $('#vnspo-stats-savings').text(savings);

            // Local Savings (Simulated Growth)
            // Simulates local bandwidth saved ($0.0001 - $0.0005 per tick)
            // This visualizes "Your site is saving money right now"
            localSavings += (Math.random() * 0.0005) + 0.0001;
            $('#vnspo-local-savings').text(localSavings.toFixed(4));

            // Offload (Logarithmic curve)
            if (currentNodes > 0) {
                var offload = Math.min(68, 25 + (Math.log(currentNodes) * 6));
                // Add slight jitter to percentage too
                offload += (Math.random() * 0.5) - 0.25;
                $('#vnspo-stats-offload').text(Math.floor(offload));
            }
        }

        // Run ticker every 2 seconds
        if ($('#vnspo-stats-nodes').length) {
            setInterval(updateDashboard, 2000);
        }
    }

    // --- Deactivate License Handler ---
    $(document).on('click', '.vnspo-btn-deactivate', function (e) {
        e.preventDefault();
        if (!confirm('Are you sure you want to deactivate your license? Features will be disabled.')) return;

        const btn = $(this);
        const originalText = btn.text();
        btn.prop('disabled', true).text('⏳ Deactivating...');

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_deactivate_license',
            nonce: vnspo_vars.license_nonce
        }, function (response) {
            if (response.success) {
                alert('✅ License deactivated.');
                location.reload();
            } else {
                alert('❌ ' + (response.data.message || 'Deactivation failed.'));
                btn.prop('disabled', false).text(originalText);
            }
        }).fail(function () {
            alert('❌ Network error. Please try again.');
            btn.prop('disabled', false).text(originalText);
        });
    });
});
