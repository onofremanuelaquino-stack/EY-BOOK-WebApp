<?php $tab = basename($_SERVER['SCRIPT_NAME'], '.php');
$adminTabs = ['admin' => ['Rentals', '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>'], 'admin-cameras' => ['Cameras', '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/></svg>'], 'admin-users' => ['Users', '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>']]; ?>
<div class="admin-head">
  <div><span class="eyebrow">Admin console</span><h1><?= e($adminTitle ?? 'Admin') ?></h1></div>
</div>
<nav class="tabs" aria-label="Admin sections">
  <?php foreach ($adminTabs as $file => [$label, $icon]): ?>
  <a class="<?= $tab === $file ? 'on' : '' ?>"<?= $tab === $file ? ' aria-current="page"' : '' ?> href="<?= base_url('pages/' . $file . '.php') ?>"><?= $icon ?><?= $label ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($f = flash()): ?><p class="<?= $f[0] === 'error' ? 'alert' : 'success' ?>" role="<?= $f[0] === 'error' ? 'alert' : 'status' ?>"><?= e($f[1]) ?></p><?php endif; ?>
