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