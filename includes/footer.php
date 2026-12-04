</main>
<footer class="footer">&copy; <?= date('Y') ?> EyBook Camera Rental</footer>

<!-- AI assistant widget -->
<button id="ai-toggle" class="ai-toggle" aria-label="Open AI assistant">Ask EyBook</button>
<section id="ai-panel" class="ai-panel" hidden>
  <div class="ai-head">EyBook Assistant <span><button id="ai-clear" class="ai-clear" title="Start a new chat">New chat</button><button id="ai-close" aria-label="Close">×</button></span></div>
  <div id="ai-log" class="ai-log">
    <div class="msg bot">Hi! Tell me what you're shooting (wedding, vlog, travel…) and your budget, and I'll recommend gear.</div>
  </div>
  <form id="ai-form" class="ai-form">
    <input id="ai-input" placeholder="e.g. Best camera for a beach wedding under ₱2000/day?" autocomplete="off" required>
    <button>Send</button>
  </form>
</section>
<script>window.AI_ENDPOINT = <?= json_encode(base_url('api/ai-chat.php')) ?>;</script>
<script src="<?= base_url('assets/js/app.js') ?>"></script>
</body>
</html>
