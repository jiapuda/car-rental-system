(() => {
    const widget = document.querySelector('[data-notification-widget]');
    if (!widget) return;
    const toggle = widget.querySelector('.notification-toggle');
    const panel = widget.querySelector('.notification-panel');
    const count = widget.querySelector('.notification-count');
    const list = widget.querySelector('[data-notification-list]');
    const mark = widget.querySelector('[data-read-all]');
    let busy = false;
    let last = '';
    async function refresh(read = false) {
        if (busy) return;
        busy = true;
        mark.disabled = true;
        try {
            const options = {cache:'no-store', credentials:'same-origin'};
            if (read) Object.assign(options, {method:'POST', body:new URLSearchParams({action:'read_all', csrf:widget.dataset.csrf})});
            const response = await fetch('notifications_api.php', options);
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error('Unavailable');
            count.hidden = data.unread === 0;
            count.textContent = data.unread > 99 ? '99+' : String(data.unread);
            toggle.setAttribute('aria-label', `Notifications, ${data.unread} unread`);
            const signature = JSON.stringify(data.notifications);
            if (signature !== last) {
                last = signature;
                list.replaceChildren();
                if (!data.notifications.length) list.textContent = 'No notifications yet.';
                for (const item of data.notifications) {
                    const link = document.createElement('a');
                    link.className = 'notification-item' + (Number(item.is_read) ? '' : ' unread');
                    link.href = 'index.php?page=' + encodeURIComponent(item.target_page);
                    for (const [tag, value] of [['strong',item.title],['span',item.message],['small',item.created_at]]) {
                        const el = document.createElement(tag); el.textContent = value; link.append(el);
                    }
                    list.append(link);
                }
            }
            widget.dispatchEvent(new CustomEvent('notifications:updated', {bubbles:true, detail:{unread:data.unread}}));
            mark.disabled = data.unread === 0;
        } catch (error) {
            last = ''; list.textContent = 'Notifications unavailable. Please try again.';
        } finally { busy = false; }
    }
    function setOpen(open) { panel.hidden = !open; toggle.setAttribute('aria-expanded', String(open)); if (open) refresh(); }
    toggle.addEventListener('click', () => setOpen(panel.hidden));
    mark.addEventListener('click', () => refresh(true));
    document.addEventListener('click', e => { if (!widget.contains(e.target)) setOpen(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); toggle.focus(); } });
    refresh();
    setInterval(() => { if (!document.hidden) refresh(); }, 10000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
