// assets/js/session_timeout.js
// Automatic session timeout handler for Safari Moto

(function () {
    // 10 minutes total = 600 seconds
    // Warning shows at 9 minutes (540 seconds)
    const INACTIVITY_LIMIT = 540000; // 9 minutes in ms
    const WARNING_DURATION = 60; // 60 seconds

    let inactivityTimer;
    let warningTimer;
    let countdownInterval;
    let secondsRemaining = WARNING_DURATION;
    let modalElement;
    let bootstrapModal;

    // Get configuration passed from PHP
    const config = window.sessionTimeoutConfig || {
        logoutUrl: '/safari_moto/pages/logout.php',
        keepaliveUrl: '/safari_moto/keepalive.php'
    };

    function init() {
        modalElement = document.getElementById('sessionTimeoutModal');
        if (!modalElement) return;

        // Initialize Bootstrap modal if available
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrapModal = new bootstrap.Modal(modalElement, {
                backdrop: 'static',
                keyboard: false
            });
        }

        // Set up action on "Stay Logged In" button
        const stayBtn = document.getElementById('sessionStayBtn');
        if (stayBtn) {
            stayBtn.addEventListener('click', extendSession);
        }

        // Bind user activity listeners
        resetInactivityTimer();
        const events = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart'];
        events.forEach(event => {
            document.addEventListener(event, resetInactivityTimer, true);
        });
    }

    function resetInactivityTimer() {
        // If the warning modal is currently showing, do not reset the timer on general activity
        if (modalElement && modalElement.classList.contains('show')) {
            return;
        }

        clearTimeout(inactivityTimer);
        inactivityTimer = setTimeout(showWarning, INACTIVITY_LIMIT);
    }

    function showWarning() {
        // Stop listening to general activity so user must click the button
        secondsRemaining = WARNING_DURATION;
        updateCountdownText();

        // Show warning modal
        if (bootstrapModal) {
            bootstrapModal.show();
        } else {
            // Fallback manual display if bootstrap object isn't ready
            modalElement.style.display = 'block';
            modalElement.classList.add('show');
            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade show';
            backdrop.id = 'sessionModalBackdrop';
            document.body.appendChild(backdrop);
        }

        // Start countdown
        countdownInterval = setInterval(function () {
            secondsRemaining--;
            updateCountdownText();

            if (secondsRemaining <= 0) {
                clearInterval(countdownInterval);
                logout();
            }
        }, 1000);
    }

    function updateCountdownText() {
        const timerText = document.getElementById('sessionTimeoutCountdown');
        if (timerText) {
            timerText.textContent = secondsRemaining;
        }
    }

    function extendSession() {
        // Clear countdown
        clearInterval(countdownInterval);

        // Hide warning modal
        if (bootstrapModal) {
            bootstrapModal.hide();
        } else {
            modalElement.style.display = 'none';
            modalElement.classList.remove('show');
            const backdrop = document.getElementById('sessionModalBackdrop');
            if (backdrop) backdrop.remove();
        }

        // Ping keepalive endpoint to extend server session
        fetch(config.keepaliveUrl)
            .then(response => {
                if (!response.ok) {
                    console.error('Failed to extend session on server');
                }
            })
            .catch(error => {
                console.error('Error during session extension:', error);
            });

        // Restart monitoring inactivity
        resetInactivityTimer();
    }

    function logout() {
        window.location.href = config.logoutUrl;
    }

    // Run initialization once DOM is loaded
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
