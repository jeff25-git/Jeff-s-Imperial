(() => {
  const panel = document.getElementById('scheduleNotifications');
  if (!panel) return;
  const list = document.getElementById('scheduleNotificationList');
  const count = document.getElementById('notificationCount');
  const error = document.getElementById('scheduleNotificationError');
  const markRead = document.getElementById('markNotificationsRead');
  const bell = document.getElementById('notificationBell');
  const badge = document.getElementById('notificationBadge');
  function updateUnread(unread) {
    count.textContent = unread ? `(${unread} new)` : '';
    badge.hidden = !unread;
    badge.textContent = Number(unread) > 99 ? '99+' : String(unread);
    bell.setAttribute('aria-label', unread ? `Notifications, ${unread} unread` : 'Notifications');
    markRead.disabled = !unread;
  }
  function setOpen(open, focus = false) {
    panel.hidden = !open;
    bell.setAttribute('aria-expanded', String(open));
    if (focus) (open ? panel.querySelector('.schedule-message, .schedule-waiting, #markNotificationsRead') : bell)?.focus();
  }
  bell.addEventListener('click', () => {
    setOpen(panel.hidden);
    if (!panel.hidden) refresh();
  });
  bell.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown') { event.preventDefault(); setOpen(true, true); }
  });
  document.addEventListener('click', (event) => {
    if (!event.target.closest('.notification-center')) setOpen(false);
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !panel.hidden) setOpen(false, true);
  });
  panel.parentElement.addEventListener('focusout', (event) => {
    if (event.relatedTarget && !panel.parentElement.contains(event.relatedTarget)) setOpen(false);
  });
  function openAppointment(id) {
    const appointmentId = Number(id);
    if (!Number.isInteger(appointmentId) || appointmentId <= 0) return;
    const row = document.querySelector(`[data-client-appointment="${appointmentId}"]`);
    if (!row) {
      window.location.assign(`dashboard.php?view=myappointments&appointment=${appointmentId}`);
      return;
    }
    setOpen(false);
    goToView('myappointments');
    document.querySelectorAll('.notification-appointment-highlight').forEach((item) => item.classList.remove('notification-appointment-highlight'));
    row.classList.add('notification-appointment-highlight');
    row.tabIndex = -1;
    row.focus({preventScroll: true});
    row.scrollIntoView({behavior: 'smooth', block: 'center'});
  }
  const dateFormat = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', year: 'numeric', month: 'long', day: 'numeric' });
  const timeFormat = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit' });
  let signature = null;
  let busy = false;
  function paragraph(text, className = '') {
    const element = document.createElement('p');
    element.textContent = text;
    element.className = className;
    return element;
  }
  async function updateAppointmentCards() {
    const [bookings, summary] = await Promise.all([apiCall('api/appointments.php', 'GET'), apiCall('api/stats.php', 'GET')]);
    for (const appointment of bookings.appointments) {
      const row = document.querySelector(`[data-client-appointment="${Number(appointment.id)}"]`);
      if (!row) continue;
      const date = new Date(`${appointment.appointment_date}T${appointment.appointment_time}:00+08:00`);
      row.querySelector('[data-schedule-date]').textContent = appointment.status === 'pending' ? 'Being assigned' : dateFormat.format(date);
      row.querySelector('[data-schedule-time]').textContent = appointment.status === 'pending' ? 'Await notification' : timeFormat.format(date);
      const badge = row.querySelector('.status-badge');
      badge.textContent = appointment.status === 'pending' ? 'Scheduling' : appointment.status;
      badge.className = `status-badge status-${appointment.status}`;
    }
    const upcoming = document.getElementById('clientNextAppointment');
    const next = summary.stats.next_appointment;
    if (upcoming && next) {
      const date = new Date(`${next.appointment_date}T${next.appointment_time}:00+08:00`);
      upcoming.querySelector('.value').textContent = next.status === 'pending' ? 'Schedule being assigned' : `${dateFormat.format(date)} · ${timeFormat.format(date)}`;
      upcoming.querySelector('.delta').textContent = `${next.service_name} with ${next.barber_name}`;
    }
  }
  async function refresh() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const data = await apiCall('api/notifications.php', 'GET');
      const nextSignature = JSON.stringify([data.notifications, data.pending]);
      if (signature !== nextSignature) {
        await updateAppointmentCards();
        list.replaceChildren();
        for (const pending of data.pending) {
          const remaining = Math.max(0, Math.ceil((Number(pending.schedule_due_at) * 1000 - Date.now()) / 1000));
          const message = pending.schedule_error || (pending.schedule_due_at
            ? `Booking #${pending.id}: scheduling automatically${remaining > 0 ? ` · about ${remaining} seconds remaining` : ' · confirmation on the way'}.`
            : `Booking #${pending.id}: existing pending request. Please contact the shop about your schedule.`);
          const waiting = document.createElement('button');
          waiting.type = 'button';
          waiting.className = 'schedule-waiting';
          waiting.textContent = message;
          waiting.addEventListener('click', () => openAppointment(pending.id));
          list.append(waiting);
        }
        for (const notification of data.notifications) {
          const item = document.createElement('button');
          item.type = 'button';
          item.className = notification.read_at ? 'schedule-message' : 'schedule-message unread';
          const message = document.createElement('span');
          message.className = 'notification-message-text';
          message.textContent = notification.message;
          item.append(message);
          const timestamp = document.createElement('small');
          const date = new Date(notification.created_at.replace(' ', 'T') + 'Z');
          timestamp.textContent = `${dateFormat.format(date)} · ${timeFormat.format(date)}`;
          item.append(timestamp);
          item.addEventListener('click', async () => {
            item.disabled = true;
            try {
              if (!notification.read_at) {
                const result = await apiCall('api/notifications.php', 'POST', {token: panel.dataset.token, notification_id: notification.id});
                updateUnread(result.unread);
                item.classList.remove('unread');
              }
              openAppointment(notification.appointment_id);
              await refresh();
            } catch (failure) { error.textContent = failure.message; }
            finally { item.disabled = false; }
          });
          list.append(item);
        }
        if (!data.pending.length && !data.notifications.length) list.append(paragraph('No schedule updates yet.', 'empty-note'));
        signature = nextSignature;
      }
      updateUnread(data.unread);
      error.textContent = '';
    } catch (failure) {
      error.textContent = 'Unable to check schedule updates. Retrying automatically.';
    } finally { busy = false; }
  }
  markRead.addEventListener('click', async () => {
    markRead.disabled = true;
    try {
      const result = await apiCall('api/notifications.php', 'POST', {token: panel.dataset.token});
      updateUnread(result.unread);
      await refresh();
    } catch (failure) { error.textContent = failure.message; markRead.disabled = false; }
  });
  refresh();
  const target = new URLSearchParams(window.location.search);
  if (target.get('view') === 'myappointments') {
    goToView('myappointments');
    if (target.get('appointment') && document.querySelector(`[data-client-appointment="${Number(target.get('appointment'))}"]`)) openAppointment(target.get('appointment'));
  }
  setInterval(refresh, 2000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
