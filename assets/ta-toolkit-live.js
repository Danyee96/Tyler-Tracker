(() => {
  const frame = document.querySelector('#ta-toolkit-frame');
  if (!frame) return;
  const origin = new URL(frame.dataset.src).origin;
  const csrf = document.querySelector('meta[name=csrf]').content;

  const navigation = document.querySelector('#ta-live-navigation');
  function navigationLink(item) {
    if (typeof item.page !== 'string' || !/^[a-z][a-z0-9-]{0,79}$/.test(item.page)) return null;
    const link = document.createElement('a');
    link.href = item.page === 'settings' ? 'ta-toolkit.php?section=tools' : 'ta-toolkit.php?page=' + encodeURIComponent(item.page);
    const icon = document.createElement('span');
    icon.className = 'ta-source-icon';
    icon.textContent = item.icon || '◇';
    icon.setAttribute('aria-hidden', 'true');
    const text = document.createElement('span');
    text.textContent = item.label;
    link.append(icon, text);
    if (item.active) {
      link.className = 'on';
      link.setAttribute('aria-current', 'page');
    }
    return link;
  }
  function renderNavigation(items) {
    if (!navigation || !Array.isArray(items) || !items.length) return;
    const nodes = [];
    for (const item of items) {
      if (typeof item.label !== 'string') continue;
      if (!Array.isArray(item.children)) {
        const link = navigationLink(item);
        if (link) nodes.push(link);
        continue;
      }
      const group = document.createElement('details');
      group.className = 'toolkit-submenu';
      const previous = [...navigation.querySelectorAll('details')].find(details => details.querySelector('summary')?.textContent === item.label);
      group.open = previous ? previous.open : item.children.some(child => child.active);
      const summary = document.createElement('summary');
      summary.textContent = item.label;
      const links = document.createElement('div');
      links.className = 'toolkit-submenu-items';
      item.children.forEach(child => {
        const link = navigationLink(child);
        if (link) links.append(link);
      });
      if (links.childElementCount) {
        group.append(summary, links);
        nodes.push(group);
      }
    }
    if (nodes.length) {
      navigation.replaceChildren(...nodes);
      frame.contentWindow.postMessage({type:'ta-master-navigation-ready'}, origin);
    }
  }

  window.addEventListener('message', async event => {
    if (event.origin !== origin || event.source !== frame.contentWindow) return;
    const request = event.data;
    if (request?.type === 'ta-master-navigation') {
      renderNavigation(request.items);
      return;
    }
    if (!request || request.type !== 'ta-master-request' || !Number.isInteger(request.id) ||
        typeof request.query !== 'string' || request.query.length > 4000) return;

    let status = 502;
    let payload = {ok:false,error:'The TA Toolkit connection is unavailable.'};
    try {
      const response = await fetch('ta-toolkit-api.php', {
        method:'POST',
        headers:{'X-CSRF-Token':csrf},
        body:new URLSearchParams(request.query),
        credentials:'same-origin',
      });
      status = response.status;
      payload = await response.json();
    } catch (error) {
      // The source interface displays the connection error and can retry.
    }
    if (event.source === frame.contentWindow) {
      event.source.postMessage({type:'ta-master-response', id:request.id, status, payload}, origin);
    }
  });
  frame.src = frame.dataset.src;
})();
