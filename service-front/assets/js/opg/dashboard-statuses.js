$(document).ready(function () {
  // Get an array of the LPA IDs to check for a status update
  var ids = $('div[data-refresh-id]')
    .map(function () {
      return this.getAttribute('data-refresh-id');
    })
    .get();

  var statusClassMap = {
    created: 'govuk-tag--grey',
    started: 'govuk-tag--grey',
    completed: 'govuk-tag--grey',
    waiting: 'govuk-tag--blue',
    received: 'govuk-tag--purple',
    checking: 'govuk-tag--magenta',
    processed: 'govuk-tag--green',
  }

  if (ids.length > 0) {
    $.ajax({
      url: '/user/dashboard/statuses/' + ids.join(),
      dataType: 'json',
      headers: {
        'X-SessionReadOnly': 'true',
        Accept: 'application/json',
        'Accept-Language': 'en',
      },
      success: function (results) {
        // Loop through all the ids that were requested and update the text css style to the new status
        ids.forEach(function (lpaId) {

          var lpaResult = results[lpaId];
          var div = $('div[data-refresh-id=' + lpaId + ']');
          var statusIndicator = div.find('.app-card__tag');

          if (lpaResult && lpaResult['found']) {
            // Get the status from the returned data
            var newStatus = lpaResult['status'].toLowerCase();
            var newStatusCapitalised = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);

            // Store current status then update style on the status indicator
            var currentStatus = statusIndicator.html().trim().toLowerCase();

            statusIndicator.html(newStatusCapitalised);

            statusIndicator.removeClass(statusClassMap[currentStatus]);
            statusIndicator.addClass(statusClassMap[newStatus]);
            statusIndicator.attr('data-cy', 'app-status-' + newStatus);

            // Update the status link with the new status
            var link = $('a[id=status-description-link-' + lpaId + ']');
            link.attr('href', '/lpa/' + lpaId + '/status');
            link.attr(
              'data-analytics-click',
              'page:link:View ' + newStatusCapitalised + ' message',
            );
          }

          // mark the status as "refreshed", whether the status update was successful or not
          statusIndicator.attr('data-refreshed', 'true');
        });
      },
      error: function (jqXHR, textStatus, errorThrown) {
        console.error(textStatus + ' ' + errorThrown);
      },
    });
  }
});
