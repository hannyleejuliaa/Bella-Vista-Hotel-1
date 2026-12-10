<!-- BELLA VISTA CUSTOMER ASSISTANT (include once per page, before </body>) -->
<!-- Round button that opens/closes the chat window -->
<button id="chatToggle" class="chat-toggle" type="button"
        aria-label="Open customer assistant" aria-expanded="false" aria-controls="chatWindow"
        title="Need help? Chat with us">
    <span class="chat-toggle-icon" aria-hidden="true">&#128172;</span>
</button>

<!-- The chat window itself (hidden until the button is clicked) -->
<section id="chatWindow" class="chat-window" role="dialog" aria-label="Bella Vista customer assistant" hidden>
    <!-- Chat title bar with close button -->
    <header class="chat-header">
        <div>
            <strong>Bella Vista Assistant</strong>
            <small>Automated answers, available 24/7</small>
        </div>
        <button id="chatClose" class="chat-close" type="button" aria-label="Close chat">&times;</button>
    </header>

    <!-- Area where chat messages appear -->
    <div id="chatMessages" class="chat-messages" aria-live="polite"></div>

    <!-- Area where clickable answer options appear -->
    <div id="chatOptions" class="chat-options"></div>
</section>

<!-- Chatbot logic (see chatbot.js) -->
<script src="chatbot.js"></script>