ewma.dev = {

    bind: function () {
        var $window = $(window);

        var $nav = $("<div/>").attr("id", "ewma_dev_nav").css({
            position: 'fixed',
            zIndex:   1000000
        }).appendTo($("body"));

        var $console = $("<div/>").attr("id", "ewma_dev_console").css({
            position: 'fixed',
            left:     0,
            top:      0,
            zIndex:   1000000
        }).appendTo($("body"));

        //

        $window.click(function () {
            $nav.hide();
        });

        var target;

        $window.mouseover(function (e) {
            target = e.target;

            cursorPosition = {
                left: e.clientX,
                top:  e.clientY
            }
        });

        var cursorPosition = {
            left: 0,
            top:  0
        };

        //

        $window.rebind("keydown.ewma_dev", function (e) {

            // alt+q

            if (e.which === 81 && e.altKey) {
                var $target = $(target);

                var branch = [];

                do {
                    var classAttr = $target.attr("class");

                    if (classAttr) {
                        var classes = classAttr.split(/\s+/);

                        for (var i in classes) {
                            var className = classes[i];

                            if (className.indexOf('__') !== -1) {
                                branch.push(className);
                            }
                        }
                    }

                    $target = $target.parent();
                } while ($target.length);

                ewma.request('\\ewma~html/dev/xhr:getNavData', {
                    branch: branch
                }, function (response) {
                    ewma.processResponse(response);

                    var width = $nav.width();
                    var height = $nav.height();
                    var windowWidth = $window.width();
                    var windowHeight = $window.height();

                    var left = cursorPosition.left - 10;
                    if (left + width > windowWidth) {
                        left = cursorPosition.left + 10 - width;
                    }

                    var top = cursorPosition.top - 10;
                    if (top + height > windowHeight) {
                        top = cursorPosition.top + 10 - height;
                    }

                    $nav.css({
                        left: left,
                        top:  top
                    }).show();
                });
            }

            // alt+c

            if (e.which === 67 && e.altKey) {
                ewma.request('\\ewma~html/dev/xhr:loadConsole', {}, function (response) {
                    ewma.processResponse(response);

                    $console.show();

                    $window.rebind("keydown.ewma_dev_console__esc", function (e) {

                        // esc

                        if (e.which === 27) {
                            $console.hide();

                            e.stopPropagation();

                            $window.unbind("keydown.ewma_dev_console__esc");
                        }
                    });
                });
            }
        });
    }
}

$(document).ready(function () {
    ewma.dev.bind();

    // ewma.log.events.trigger = 1;
});
