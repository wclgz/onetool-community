jQuery(function ($) {
    $.ajaxSetup({
        beforeSend: function (xhr, settings) {
            var token = $('meta[name="csrf-token"]').attr('content') || '';
            if (token && settings.type && settings.type.toUpperCase() !== 'GET') {
                xhr.setRequestHeader('X-CSRF-Token', token);
            }
        }
    });
});
