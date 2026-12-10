(function () {
  var panel = document.getElementById('published-content');
  if (!panel) return;
  panel.addEventListener('error', function (event) {
    if (event.target.matches('.trending-thumbnail > img')) event.target.hidden = true;
  }, true);
  panel.querySelectorAll('.trending-thumbnail > img').forEach(function (image) {
    if (image.complete && image.naturalWidth === 0) image.hidden = true;
  });
  function drawTrend() {
    var chart = panel.querySelector('.trending-history-chart');
    if (!chart) return;
    chart.innerHTML = FLU.spark(JSON.parse(chart.dataset.values), 320, 60, undefined, JSON.parse(chart.dataset.labels));
  }
  drawTrend();
  if (panel.dataset.enabled !== '1') return;
  var csrf = document.querySelector('meta[name=csrf]').content;
  var params = new URLSearchParams(location.search);
  if (panel.dataset.trending === '1') params.set('trending', '1');
  else {
    params.delete('trending');
    params.set('account_id', panel.dataset.accountId);
  }
  var lastHtml = panel.innerHTML.trim();
  function filterValues() {
    var form = panel.querySelector('form');
    return form ? new URLSearchParams(new FormData(form)).toString() : '';
  }
  var initialFilters = filterValues();
  async function refresh() {
    var delay = 60000;
    if (!document.hidden) {
      try {
        var response = await fetch('social-content-status.php', {
          method: 'POST', credentials: 'same-origin',
          headers: {'X-CSRF': csrf}, body: params
        });
        if (response.status >= 400 && response.status < 500) return;
        if (!response.ok) throw Error();
        var result = await response.json();
        var html = result.html.trim();
        if (html !== lastHtml && filterValues() === initialFilters && !panel.contains(document.activeElement)) {
          panel.innerHTML = html;
          drawTrend();
          lastHtml = html;
          initialFilters = filterValues();
        }
        if (result.pending) delay = 10000;
      } catch (error) {
        delay = 15000;
      }
    }
    setTimeout(refresh, delay);
  }
  setTimeout(refresh, 1000);
})();
