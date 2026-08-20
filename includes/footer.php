<?php
$path_prefix = isset($depth) ? str_repeat('../', $depth) : '';
?>
<!-- SITE FOOTER -->
<footer class="site-footer">
    <div style="max-width:1200px;margin:0 auto;">
        <div class="row g-5">

            <div class="col-lg-4">
                <div class="footer-brand">
                    <a href="<?php echo $path_prefix; ?>index.php" style="display:flex;align-items:center;gap:10px;text-decoration:none;">
                        <div style="width:28px;height:28px;background:var(--accent);border-radius:4px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:14px;flex-shrink:0;">
                            <i class="fa-solid fa-motorcycle"></i>
                        </div>
                        <span style="font-size:15px;font-weight:700;color:var(--white);">Safari Moto</span>
                    </a>
                </div>
                <p class="footer-desc">
                    Vehicle rental made simple. Choose a vehicle, pick your dates, and get moving.
                    Available in Nairobi and surrounding areas.
                </p>
            </div>

            <div class="col-6 col-lg-2 offset-lg-1">
                <p class="footer-heading">Company</p>
                <div class="footer-links">
                    <a href="<?php echo $path_prefix; ?>pages/about.php">About us</a>
                    <a href="<?php echo $path_prefix; ?>pages/faq.php">FAQ</a>
                    <a href="<?php echo $path_prefix; ?>pages/contact.php">Contact</a>
                    <a href="<?php echo $path_prefix; ?>pages/terms.php">Terms</a>
                </div>
            </div>

            <div class="col-6 col-lg-2">
                <p class="footer-heading">Fleet</p>
                <div class="footer-links">
                    <a href="<?php echo $path_prefix; ?>index.php#vehicles">Motorcycles</a>
                    <a href="<?php echo $path_prefix; ?>index.php#vehicles">Sedans</a>
                    <a href="<?php echo $path_prefix; ?>index.php#vehicles">SUVs</a>
                    <a href="<?php echo $path_prefix; ?>index.php#vehicles">Vans</a>
                </div>
            </div>

            <div class="col-6 col-lg-2">
                <p class="footer-heading">Account</p>
                <div class="footer-links">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <a href="<?php echo ($_SESSION['role'] === 'admin') ? $path_prefix . 'admin/dashboard.php' : $path_prefix . 'user/dashboard.php'; ?>">Dashboard</a>
                        <a href="<?php echo $path_prefix; ?>pages/logout.php">Sign out</a>
                    <?php else: ?>
                        <a href="<?php echo $path_prefix; ?>pages/login.php">Sign in</a>
                        <a href="<?php echo $path_prefix; ?>pages/register.php">Register</a>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <div class="footer-bottom">
            <p class="footer-copy">
                &copy; <?php echo date('Y'); ?> Safari Moto. All rights reserved.
            </p>
            <p class="footer-copy">
                Built with PHP &amp; MySQL &mdash; Running on XAMPP
            </p>
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Sidebar Toggle (dashboard pages) -->
<script>
(function () {
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar   = document.getElementById('appSidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('active');
        });
    }
})();
</script>
<?php if (isset($extra_js)) echo $extra_js; ?>

<!-- Chatbot UI (Floating button + modal) -->
<div id="chatbotToggle" style="position:fixed;bottom:24px;right:24px;z-index:1050;">
    <button type="button" class="btn btn-primary rounded-circle" style="width:56px;height:56px;box-shadow:0 4px 12px rgba(0,0,0,0.15);" data-bs-toggle="modal" data-bs-target="#chatbotModal">
        <i class="fa-solid fa-comment-dots" style="font-size:1.5rem;"></i>
    </button>
</div>

<div class="modal fade" id="chatbotModal" tabindex="-1" aria-labelledby="chatbotModalLabel" aria-hidden="true" style="z-index:1055;">
  <div class="modal-dialog modal-dialog-scrollable" style="max-width:420px;">
    <div class="modal-content" style="background:var(--surface);border-radius:var(--radius-card);">
      <div class="modal-header" style="border-bottom:1px solid var(--border);">
        <h5 class="modal-title" id="chatbotModalLabel" style="color:var(--white);">Safari Moto Assistant</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" style="padding:0;">
        <div id="chatbotMessages" style="height:300px;overflow-y:auto;padding:16px;background:var(--surface);color:var(--white);font-family:Arial,Helvetica, sans-serif;">
          <!-- Messages will be appended here -->
        </div>
        <div class="input-group" style="padding:8px 12px; border-top:1px solid var(--border); background:var(--surface-dark);">
          <input type="text" id="chatbotInput" class="form-control" placeholder="Ask me anything..." autocomplete="off" />
          <button class="btn btn-primary" id="chatbotSendBtn" type="button">Send</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
// Inline chatbot script
document.addEventListener('DOMContentLoaded', function () {
  const sendBtn = document.getElementById('chatbotSendBtn');
  const input = document.getElementById('chatbotInput');
  const messagesDiv = document.getElementById('chatbotMessages');

  function appendMessage(content, fromUser) {
    const msg = document.createElement('div');
    msg.style.marginBottom = '8px';
    msg.style.display = 'flex';
    msg.style.justifyContent = fromUser ? 'flex-end' : 'flex-start';
    const bubble = document.createElement('div');
    bubble.textContent = content;
    bubble.style.padding = '8px 12px';
    bubble.style.borderRadius = '12px';
    bubble.style.maxWidth = '80%';
    bubble.style.background = fromUser ? 'var(--primary)' : 'var(--surface)';
    bubble.style.color = fromUser ? 'var(--white)' : 'var(--white)';
    msg.appendChild(bubble);
    messagesDiv.appendChild(msg);
    messagesDiv.scrollTop = messagesDiv.scrollHeight;
  }

  async function sendMessage() {
    const text = input.value.trim();
    if (!text) return;
    appendMessage(text, true);
    input.value = '';
    const loading = document.createElement('div');
    loading.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> ';
    messagesDiv.appendChild(loading);
    try {
      const response = await fetch('/safari_moto/chatbot_endpoint.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message: text })
      });
      const data = await response.json();
      appendMessage(data.response || 'Sorry, I could not process that.', false);
    } catch (e) {
      console.error(e);
      appendMessage('Error contacting assistant.', false);
    } finally {
      loading.remove();
    }
  }

  sendBtn.addEventListener('click', sendMessage);
  input.addEventListener('keypress', function (e) { if (e.key === 'Enter') sendMessage(); });
});
</script>

<?php if (isset($_SESSION['user_id'])): ?>
<!-- Session Timeout Expiry Warning Modal -->
<div class="modal fade" id="sessionTimeoutModal" tabindex="-1" aria-labelledby="sessionTimeoutModalLabel" aria-hidden="true" style="z-index: 1060;">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
    <div class="modal-content" style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-card); color: var(--white);">
      <div class="modal-header" style="border-bottom: 1px solid var(--border);">
        <h5 class="modal-title" id="sessionTimeoutModalLabel" style="font-weight: 600;">
          <i class="fa-solid fa-triangle-exclamation" style="margin-right: 8px; color: var(--accent);"></i>Session Expiry Warning
        </h5>
      </div>
      <div class="modal-body" style="font-size: 14px; line-height: 1.5; padding: 20px;">
        Your session will expire in <strong id="sessionTimeoutCountdown" style="font-size: 16px; color: var(--accent);">60</strong> seconds. Click 'Stay Logged In' to continue your session.
      </div>
      <div class="modal-footer" style="border-top: 1px solid var(--border); justify-content: flex-end; gap: 8px;">
        <button type="button" class="btn btn-primary" id="sessionStayBtn" style="background: var(--accent); color: var(--black); border-color: var(--accent); font-weight: 600;">
          Stay Logged In
        </button>
      </div>
    </div>
  </div>
</div>

<script>
  window.sessionTimeoutConfig = {
    logoutUrl: '<?php echo $path_prefix; ?>pages/logout.php',
    keepaliveUrl: '<?php echo $path_prefix; ?>keepalive.php'
  };
</script>
<script src="<?php echo $path_prefix; ?>assets/js/session_timeout.js"></script>
<?php endif; ?>

</body>
</html>
