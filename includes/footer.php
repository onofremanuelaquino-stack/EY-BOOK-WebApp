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