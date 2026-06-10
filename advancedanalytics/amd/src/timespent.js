define(['jquery', 'core/config', 'core/log'], function($, cfg, log) {
    return {
        init: function(courseid) {
            let idleTime = 0;
            const pingInterval = 10;
            const maxIdleTime = 300;

            const resetIdle = function() {
                idleTime = 0;
                $('#tracker-status').text('Active').removeClass('badge-warning').addClass('badge-success');
            };

            $(window).on('mousemove keydown scroll click', resetIdle);

            setInterval(function() {
                idleTime += pingInterval;

                if (idleTime < maxIdleTime) {
                    $.post(cfg.wwwroot + '/local/advancedanalytics/ping.php', {
                        sesskey: cfg.sesskey,
                        courseid: courseid,
                        pinginterval: pingInterval
                    }).done(function(response) {
                        try {
                            let data = JSON.parse(response);
                            if (data.status === 'success') {
                                $('#live-time-spent-display').text(data.new_total + ' seconds');
                            }
                        } catch (e) {
                            // Grunt-safe logging using Moodle's core/log module
                            log.error('Analytics ping failed to parse', e);
                        }
                    }).fail(function(xhr, status, error) {
                        // It's also good practice to catch network failures cleanly
                        log.error('Analytics network ping failed', error);
                    });
                } else {
                    $('#tracker-status').text('Idle (Paused)').removeClass('badge-success').addClass('badge-warning text-dark');
                }
            }, pingInterval * 1000);
        }
    };
});