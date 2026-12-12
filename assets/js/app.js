// AI chat widget
(function () {
  const toggle = document.getElementById('ai-toggle');
  const panel = document.getElementById('ai-panel');
  const log = document.getElementById('ai-log');
  const form = document.getElementById('ai-form');
  const input = document.getElementById('ai-input');
  if (!toggle) return;
  // Conversation is saved in the browser so it survives closing the panel and changing pages
  const KEY = 'eybook-chat';
  let history = [];
  try { history = JSON.parse(localStorage.getItem(KEY)) || []; } catch { history = []; }
  const save = () => localStorage.setItem(KEY, JSON.stringify(history.slice(-30)));
  const greeting = log.innerHTML;

  toggle.onclick = () => { panel.hidden = !panel.hidden; if (!panel.hidden) input.focus(); };
  document.getElementById('ai-close').onclick = () => (panel.hidden = true);

  function add(text, who) {
    const div = document.createElement('div');
    div.className = 'msg ' + who;
    div.textContent = text;
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
    return div;
  }

  history.forEach((m) => add(m.content, m.role === 'user' ? 'user' : 'bot'));

  document.getElementById('ai-clear').onclick = () => {
    history = [];
    localStorage.removeItem(KEY);
    log.innerHTML = greeting;
  };

  form.onsubmit = async (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    input.value = '';
    add(text, 'user');
    history.push({ role: 'user', content: text });
    const typing = add('Thinking…', 'bot typing');
    let res;
    try {
      res = await fetch(window.AI_ENDPOINT, {
        method: 'POST',
        credentials: 'same-origin',
        // Plain form post: InfinityFree's firewall returns 403 for JSON POSTs
        body: new URLSearchParams({ payload: JSON.stringify({ messages: history }) }),
      });
    } catch (err) {
      typing.remove();
      history.pop();
      add('Could not reach the server. Check your internet connection and try again.', 'bot');
      return;
    }
    const raw = await res.text();
    typing.remove();
    let data = null;
    try { data = JSON.parse(raw); } catch { /* not JSON: the host sent an error or security page */ }
    if (data && typeof data.reply === 'string') {
      add(data.reply, 'bot');
      if (res.ok) history.push({ role: 'assistant', content: data.reply });
      else history.pop();
      save();
    } else {
      history.pop();
      const hint = raw.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
      console.error('AI endpoint returned non-JSON', res.status, raw);
      add('The server answered with an error (HTTP ' + res.status + ')' + (hint ? ': "' + hint + '"' : '') + '. Please try again.', 'bot');
    }
  };
})();

// Live rental total on the camera page
(function () {
  const f = document.getElementById('rent-form');
  if (!f) return;
  const rate = parseFloat(f.dataset.rate);
  const out = document.getElementById('rent-total');
  f.addEventListener('change', () => {
    const s = new Date(f.start_date.value), e = new Date(f.end_date.value);
    const days = Math.round((e - s) / 86400000) + 1;
    out.textContent = days > 0 ? `${days} day(s) × ₱${rate.toLocaleString()} = ₱${(days * rate).toLocaleString()}` : '';
  });
})();

toggle.onclick = () => {
  panel.hidden = !panel.hidden;
  if (!panel.hidden) {
    try {
      input.focus({ preventScroll: true });
    } catch {
      input.focus();
    }
  }
};
