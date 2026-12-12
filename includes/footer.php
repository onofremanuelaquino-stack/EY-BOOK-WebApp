</main>
<footer class="footer"><div><strong>EyBook</strong> · Camera &amp; gear rental</div><div>&copy; <?= date('Y') ?> EyBook</div></footer>

<?php if (is_logged_in()): ?>
<!-- AI assistant widget (Google Gemini, via api/ai-chat.php) -->
<button id="ai-toggle" class="ai-toggle" aria-label="Open AI assistant" aria-controls="ai-panel"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 17l.8 2.2L22 20l-2.2.8L19 23l-.8-2.2L16 20l2.2-.8z"/></svg> Ask EyBook</button>
<section id="ai-panel" class="ai-panel" role="dialog" aria-label="EyBook Assistant" hidden>
  <div class="ai-head">EyBook Assistant <span><button id="ai-clear" class="ai-clear" title="Start a new chat">New chat</button><button id="ai-close" aria-label="Close">×</button></span></div>
  <div id="ai-log" class="ai-log" aria-live="polite">
    <div class="msg bot">Hi! Tell me what you're shooting (wedding, vlog, travel…) and your budget, and I'll recommend gear.</div>
  </div>
  <form id="ai-form" class="ai-form">
    <input id="ai-input" aria-label="Message the assistant" placeholder="e.g. Best camera for a beach wedding under ₱2000/day?" autocomplete="off" required>
    <button>Send</button>
  </form>
</section>
<?php endif; ?>

<script>
// Header dropdowns (Admin, account): click to open, click outside / Escape to close
(function () {
  const menus = document.querySelectorAll('.nav .menu');
  function closeAll(except) {
    menus.forEach(function (m) { if (m !== except) { m.classList.remove('open'); m.querySelector('.menu-btn').setAttribute('aria-expanded', 'false'); } });
  }
  menus.forEach(function (m) {
    const btn = m.querySelector('.menu-btn');
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      const open = !m.classList.contains('open');
      closeAll(m); m.classList.toggle('open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.nav .menu')) closeAll(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });
})();
</script>
<script>
(function () {
  var burger = document.getElementById('nav-burger');
  var closeBtn = document.getElementById('drawer-close');
  var drawer = document.getElementById('site-drawer');
  if (!burger || !drawer) return;

  function setDrawer(open) {
    if (open) {
      drawer.classList.add('is-open');
      burger.setAttribute('aria-expanded', 'true');
    } else {
      drawer.classList.remove('is-open');
      burger.setAttribute('aria-expanded', 'false');
    }
  }

  burger.addEventListener('click', function (e) {
    e.preventDefault();
    e.stopPropagation();
    setDrawer(!drawer.classList.contains('is-open'));
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      setDrawer(false);
    });
  }

  drawer.addEventListener('click', function (e) {
    e.stopPropagation();
    var link = e.target.closest('a');
    if (link) {
      setDrawer(false);
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && drawer.classList.contains('is-open')) {
      setDrawer(false);
    }
  });

  window.addEventListener('resize', function () {
    if (window.innerWidth > 900 && drawer.classList.contains('is-open')) {
      setDrawer(false);
    }
  });
})();
</script>

<script>window.AI_ENDPOINT = <?= json_encode(base_url('pages/assistant.php')) ?>;</script>
<script src="<?= base_url('assets/js/app.js') ?>?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
