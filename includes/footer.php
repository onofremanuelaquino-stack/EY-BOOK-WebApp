</main>
<footer class="footer"><div><strong>EyBook</strong> · Camera &amp; gear rental</div><div>&copy; <?= date('Y') ?> EyBook</div></footer>

<?php if (is_logged_in()): ?>
<!-- AI assistant widget -->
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
<script>window.AI_ENDPOINT = <?= json_encode(base_url('api/ai-chat.php')) ?>;</script>
<?php endif; ?>
<script src="<?= base_url('assets/js/app.js') ?>?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
