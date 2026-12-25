// Keep the top-bar notification count current.
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function() {
    // Refresh the authenticated user's count without reloading the page.
    const notificationLink = document.querySelector('[data-unread-url]');
    if (notificationLink) {
      const badge = notificationLink.querySelector('.topbar-notification-count');
      let pending = false;
      let timer;
      const refresh = async () => {
        if (!badge || pending || document.hidden) return;
        pending = true;
        try {
          const response = await fetch(notificationLink.dataset.unreadUrl, {
            credentials: 'same-origin', cache: 'no-store',
            headers: { Accept: 'application/json' }
          });
          if ([401,403].includes(response.status)) {
            badge.hidden = true;
            clearInterval(timer);
            return;
          }
          if (!response.ok) return;
          const data = await response.json();
          if (!Number.isInteger(data.unread) || data.unread < 0) return;
          badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
          badge.hidden = data.unread === 0;
          notificationLink.setAttribute('aria-label', 'Notifications, ' + data.unread + ' unread');
        } catch (_) {
          // Retain the last valid count during transient network failures.
        } finally { pending = false; }
      };
      timer = setInterval(refresh, 15000);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
      window.addEventListener('pageshow', refresh);
      refresh();
    }
  });
})();
