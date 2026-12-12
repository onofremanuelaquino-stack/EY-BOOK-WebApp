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
  const burger = document.getElementById('nav-burger');
  const closeBtn = document.getElementById('drawer-close');
  const drawer = document.getElementById('site-drawer');
  const backdrop = document.getElementById('nav-backdrop');
  if (!burger || !drawer || !backdrop) return;

  function setDrawer(open) {
    drawer.classList.toggle('is-open', open);
    backdrop.hidden = !open;
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.body.classList.toggle('drawer-open', open);
  }

  burger.addEventListener('click', function (e) {
    e.preventDefault();
    e.stopPropagation();
    setDrawer(!drawer.classList.contains('is-open'));
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      setDrawer(false);
    });
  }

  backdrop.addEventListener('click', function () {
    setDrawer(false);
  });

  drawer.querySelectorAll('a').forEach(function (a) {
    a.addEventListener('click', function () {
      setDrawer(false);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && drawer.classList.contains('is-open')) {
      setDrawer(false);
    }
  });

  window.addEventListener('resize', function () {
    if (window.innerWidth > 820 && drawer.classList.contains('is-open')) {
      setDrawer(false);
    }
  });
})();
</script>