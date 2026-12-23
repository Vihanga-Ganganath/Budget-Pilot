/**
 * Budget Pilot - Unified Topbar JS
 * Handles dropdown toggles for notifications and profile avatars.
 */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function() {
    const profileBtn = document.getElementById('topbarProfileDropdownBtn');
    const profilePanel = document.getElementById('topbarProfilePanel');
    const notifBtn = document.getElementById('topbarNotifBtn');
    const notifPanel = document.getElementById('topbarNotifPanel');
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
    const panels = [
      { btn: profileBtn, panel: profilePanel },
      { btn: notifBtn, panel: notifPanel }
    ];
    panels.forEach(item => {
      if (item.btn && item.panel) {
        item.btn.addEventListener('click', (e) => {
          e.stopPropagation();
          panels.forEach(other => {
            if (other.panel && other.panel !== item.panel) {
              other.panel.classList.remove('show');
            }
          });
          item.panel.classList.toggle('show');
        });
        item.panel.addEventListener('click', (e) => {
          e.stopPropagation();
        });
      }
    });
    document.addEventListener('click', () => {
      panels.forEach(item => {
        if (item.panel) item.panel.classList.remove('show');
      });
    });
  });
})();
