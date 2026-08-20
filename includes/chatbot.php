<?php
// includes/chatbot.php
// Floating chatbot button and modal markup. Uses Bootstrap 5.
?>
<!-- Chatbot Toggle Button -->
<div id="chatbotToggle" style="position:fixed;bottom:24px;right:24px;z-index:1050;">
    <button type="button" class="btn btn-primary rounded-circle" style="width:56px;height:56px;box-shadow:0 4px 12px rgba(0,0,0,0.15);" data-bs-toggle="modal" data-bs-target="#chatbotModal">
        <i class="fa-solid fa-comment-dots" style="font-size:1.5rem;"></i>
    </button>
</div>

<!-- Chatbot Modal -->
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
