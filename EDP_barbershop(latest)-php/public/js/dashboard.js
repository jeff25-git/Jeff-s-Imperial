/* ==========================================================================
   JEFF'S IMPERIAL — Dashboard interactions
   ========================================================================== */

const animation = {
  showClass: {
    popup: 'swal2-show gilded-alert-enter',
    backdrop: 'swal2-backdrop-show gilded-backdrop-enter',
  },
  hideClass: {
    popup: 'swal2-hide gilded-alert-exit',
    backdrop: 'swal2-backdrop-hide',
  },
};

function showMiniToast(text) {
  const toast = document.getElementById('miniToast');
  if (!toast) return;
  toast.textContent = text;
  toast.classList.add('show');
  clearTimeout(showMiniToast.timeout);
  showMiniToast.timeout = setTimeout(() => toast.classList.remove('show'), 2200);
}

async function apiCall(url, method, body) {
  const res = await fetch(url, {
    method,
    headers: body ? { 'Content-Type': 'application/json' } : undefined,
    body: body ? JSON.stringify(body) : undefined,
  });
  let data;
  try {
    data = await res.json();
  } catch {
    data = { ok: false, message: 'Something went wrong. Please try again.' };
  }
  if (!res.ok || !data.ok) {
    throw new Error(data.message || 'Request failed.');
  }
  return data;
}

/* --------------------------------------------------------------------------
   Navigation — switch between dashboard sections without a reload
   -------------------------------------------------------------------------- */
function goToView(viewName) {
  document.querySelectorAll('.nav-item').forEach((btn) => {
    btn.classList.toggle('active', btn.dataset.view === viewName);
  });
  document.querySelectorAll('.view').forEach((section) => {
    section.classList.toggle('hidden', section.dataset.view !== viewName);
  });
  document.querySelector('.dash-body')?.scrollTo({ top: 0, behavior: 'smooth' });
}

if (new URLSearchParams(window.location.search).get('view') === 'audit') goToView('audit');

// Draw the admin's seven-day bookings and completed-revenue chart as native SVG.
document.querySelectorAll('[data-weekly-trend]').forEach((container) => {
  let days;
  try { days = JSON.parse(container.dataset.weeklyTrend); } catch { days = []; }
  if (!Array.isArray(days) || !days.length) return;
  const width = 760, height = 250, left = 42, right = 64, top = 18, bottom = 38;
  const plotW = width - left - right, plotH = height - top - bottom;
  const maxBookings = Math.max(1, ...days.map((d) => Number(d.bookings) || 0));
  const maxRevenue = Math.max(1, ...days.map((d) => Number(d.revenue) || 0));
  const slot = plotW / days.length, barW = Math.min(38, slot * 0.46);
  const yBooking = (v) => top + plotH - (Number(v) / maxBookings) * plotH;
  const yRevenue = (v) => top + plotH - (Number(v) / maxRevenue) * plotH;
  const grid = [0, .5, 1].map((fraction) => {
    const y = top + plotH * fraction;
    const revenueTick = Math.round(maxRevenue * (1-fraction));
    const revenueLabel = revenueTick >= 1000 ? `₱${(revenueTick/1000).toFixed(revenueTick % 1000 ? 1 : 0)}k` : `₱${revenueTick}`;
    return `<line class="chart-grid" x1="${left}" y1="${y}" x2="${width-right}" y2="${y}"/><text class="chart-axis" x="${left-9}" y="${y+4}" text-anchor="end">${Math.round(maxBookings * (1-fraction))}</text><text class="chart-axis" x="${width-right+9}" y="${y+4}">${revenueLabel}</text>`;
  }).join('');
  const bars = days.map((d, i) => {
    const x = left + slot * i + (slot-barW)/2, y = yBooking(d.bookings), h = top + plotH - y;
    const title = `${d.label}: ${d.bookings} bookings, ₱${Number(d.revenue).toLocaleString()} completed revenue`;
    return `<g><title>${title}</title><rect class="chart-bar" x="${x}" y="${y}" width="${barW}" height="${Math.max(2,h)}" rx="5"/><text class="chart-day" x="${left+slot*(i+.5)}" y="${height-10}" text-anchor="middle">${d.label}</text></g>`;
  }).join('');
  const points = days.map((d, i) => `${left+slot*(i+.5)},${yRevenue(d.revenue)}`).join(' ');
  const dots = days.map((d, i) => `<circle class="chart-dot" cx="${left+slot*(i+.5)}" cy="${yRevenue(d.revenue)}" r="4"><title>${d.label}: ₱${Number(d.revenue).toLocaleString()} completed revenue</title></circle>`).join('');
  container.innerHTML = `<svg viewBox="0 0 ${width} ${height}" aria-hidden="true" focusable="false">${grid}${bars}<polyline class="chart-line" points="${points}"/>${dots}</svg>`;
});

// Refresh server-rendered cards and appointment lists after changes in another session.
const adminOverview = document.querySelector('[data-admin-stats]');
if (adminOverview) {
  const initialStats = JSON.parse(adminOverview.dataset.adminStats);
  const savedView = sessionStorage.getItem('adminRefreshView');
  if (savedView) {
    sessionStorage.removeItem('adminRefreshView');
    goToView(savedView);
  }
  let refreshing = false;
  async function refreshAdminStats() {
    if (document.hidden || refreshing || document.querySelector('.swal2-container')) return;
    refreshing = true;
    try {
      const { stats } = await apiCall('api/stats.php', 'GET');
      if (JSON.stringify(stats) !== JSON.stringify(initialStats)) {
        sessionStorage.setItem('adminRefreshView', document.querySelector('.nav-item.active')?.dataset.view || 'overview');
        window.location.reload();
      }
    } catch (error) {
      console.warn('Dashboard refresh failed:', error.message);
    } finally {
      refreshing = false;
    }
  }
  setInterval(refreshAdminStats, 15000);
  window.addEventListener('focus', refreshAdminStats);
}

function chooseService(serviceId, openBooking = false) {
  const serviceSelect = document.getElementById('bookService');
  if (!serviceSelect) return;

  serviceSelect.value = String(serviceId);
  serviceSelect.dispatchEvent(new Event('change', { bubbles: true }));
  document.querySelectorAll('.booking-service-option').forEach((option) => {
    const isSelected = option.dataset.serviceId === String(serviceId);
    option.classList.toggle('selected', isSelected);
    option.setAttribute('aria-checked', String(isSelected));
  });

  if (openBooking) goToView('book');
}

function serviceStyleTags(service) {
  const text = `${service.name} ${service.description}`.toLowerCase();
  const patterns = {
    fade: /fade|taper|burst|skin/, clipper: /buzz|crew|clipper|shave/,
    scissor: /scissor|classic|layer|textur/, beard: /beard|mustache|moustache/,
    shave: /shave|razor|head shave/, kids: /kid|child|under|gentle/,
    teen: /teen|school|mullet|low taper/, wash: /wash|style|styling/,
  };
  return Object.entries(patterns).filter(([, pattern]) => pattern.test(text)).map(([tag]) => tag);
}

function openServiceImageViewer(imageSource, imageDescription) {
  if (!imageSource) return;
  const previousFocus = document.activeElement;
  const overlay = document.createElement('div');
  overlay.className = 'service-image-viewer';
  overlay.setAttribute('role', 'dialog');
  overlay.setAttribute('aria-modal', 'true');
  overlay.setAttribute('aria-label', `Full screen photo: ${imageDescription || 'Haircut'}`);

  const closeButton = document.createElement('button');
  closeButton.type = 'button';
  closeButton.className = 'service-image-viewer-close';
  closeButton.setAttribute('aria-label', 'Close full screen photo');
  closeButton.textContent = '×';
  const image = document.createElement('img');
  image.src = imageSource;
  image.alt = imageDescription || 'Haircut photo';
  overlay.append(closeButton, image);

  const closeViewer = () => {
    overlay.remove();
    document.removeEventListener('keydown', onViewerKeydown);
    if (previousFocus instanceof HTMLElement) previousFocus.focus();
  };
  const onViewerKeydown = (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      closeViewer();
    }
  };
  closeButton.addEventListener('click', closeViewer);
  overlay.addEventListener('click', (event) => {
    if (event.target === overlay) closeViewer();
  });
  document.addEventListener('keydown', onViewerKeydown);
  document.body.append(overlay);
  closeButton.focus();
}

document.querySelectorAll('[data-view-service-image]').forEach((trigger) => {
  trigger.addEventListener('click', (event) => {
    event.stopPropagation();
    const image = trigger.matches('img') ? trigger : trigger.querySelector('img');
    const serviceCard = trigger.closest('.service-card');
    const altText = serviceCard?.querySelector('h3')?.textContent || image?.alt || trigger.getAttribute('aria-label') || 'Haircut photo';
    openServiceImageViewer(image?.currentSrc || image?.src, altText);
  });
  if (trigger.matches('img')) {
    trigger.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        const cardTitle = trigger.closest('.service-card')?.querySelector('h3')?.textContent || trigger.alt;
        openServiceImageViewer(trigger.currentSrc || trigger.src, cardTitle);
      }
    });
  }
});

function openSimilarStyles(serviceId, fromBooking = false) {
  const selected = SERVICE_CATALOG.find((service) => service.id === Number(serviceId));
  if (!selected) return;
  const selectedTags = serviceStyleTags(selected);
  const suggestions = SERVICE_CATALOG.filter((service) => service.id !== selected.id)
    .map((service) => {
      const sharedTags = serviceStyleTags(service).filter((tag) => selectedTags.includes(tag)).length;
      const sameCategory = service.category === selected.category;
      return { service, score: sharedTags * 3 + (sameCategory ? 2 : 0) };
    })
    .filter((item) => item.score > 0)
    .sort((a, b) => b.score - a.score || a.service.name.localeCompare(b.service.name))
    .slice(0, 4)
    .map((item) => item.service);

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
  const recommendationCards = suggestions.length
    ? suggestions.map((service) => `<article class="similar-style-card">
        <img data-view-service-image src="${escapeHtml(service.image)}" alt="${escapeHtml(service.name)}" loading="lazy" tabindex="0" role="button" aria-label="View ${escapeHtml(service.name)} photo full screen">
        <div class="similar-style-copy"><span>${escapeHtml(service.category)}</span><h3>${escapeHtml(service.name)}</h3>
          <p>${escapeHtml(service.description)}</p><small>${service.duration} min · ₱${Number(service.price).toLocaleString()}</small>
          <button type="button" class="similar-style-book" data-similar-select="${service.id}">Choose this cut</button>
        </div>
      </article>`).join('')
    : '<p class="similar-style-empty">There are no other services in this category yet.</p>';

  Swal.fire({
    title: 'Similar styles',
    width: 900,
    customClass: { popup: 'gilded-popup similar-styles-popup' },
    html: `<div class="similar-styles-intro"><img data-view-service-image src="${escapeHtml(selected.image)}" alt="${escapeHtml(selected.name)}" tabindex="0" role="button" aria-label="View ${escapeHtml(selected.name)} photo full screen"><div><span>${escapeHtml(selected.category)} style</span><h2>${escapeHtml(selected.name)}</h2><p>Here are other cuts from our menu with a similar style.</p></div></div><div class="similar-styles-grid">${recommendationCards}</div>`,
    showConfirmButton: false,
    showCloseButton: true,
    didOpen: () => {
      document.querySelectorAll('.similar-styles-popup [data-view-service-image]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
          event.stopPropagation();
          openServiceImageViewer(trigger.currentSrc || trigger.src, trigger.alt);
        });
        trigger.addEventListener('keydown', (event) => {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openServiceImageViewer(trigger.currentSrc || trigger.src, trigger.alt);
          }
        });
      });
      document.querySelectorAll('[data-similar-select]').forEach((button) => {
        button.addEventListener('click', () => {
          const nextServiceId = Number(button.dataset.similarSelect);
          Swal.close();
          chooseService(nextServiceId, !fromBooking);
        });
      });
    },
    ...animation,
  });
}

document.querySelectorAll('[data-similar-service-id]').forEach((button) => {
  button.addEventListener('click', (event) => {
    event.stopPropagation();
    openSimilarStyles(button.dataset.similarServiceId, button.dataset.similarFromBooking === 'true');
  });
});

document.querySelectorAll('.nav-item').forEach((btn) => {
  btn.addEventListener('click', () => goToView(btn.dataset.view));
});

document.querySelectorAll('[data-goto]').forEach((el) => {
  el.style.cursor = 'pointer';
  el.addEventListener('click', () => goToView(el.dataset.goto));
});

const quickBookBtn = document.getElementById('quickBookBtn');
if (quickBookBtn) {
  quickBookBtn.addEventListener('click', () => goToView('book'));
}

document.querySelectorAll('.service-book-btn').forEach((button) => {
  button.addEventListener('click', () => chooseService(button.dataset.serviceId, true));
});

document.querySelectorAll('.service-card').forEach((card) => {
  card.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      chooseService(card.dataset.serviceId, true);
    }
  });
});

document.querySelectorAll('.booking-service-option').forEach((option) => {
  option.addEventListener('click', () => chooseService(option.dataset.serviceId));
  option.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      chooseService(option.dataset.serviceId);
    }
  });
});

/* --------------------------------------------------------------------------
   Sign out
   -------------------------------------------------------------------------- */
const logoutBtn = document.getElementById('logoutBtn');
if (logoutBtn) {
  logoutBtn.addEventListener('click', async () => {
    const confirmation = await Swal.fire({
      icon: 'warning',
      title: 'Sign out?',
      text: 'You will need to sign in again to manage your account.',
      confirmButtonText: 'Yes, sign out',
      cancelButtonText: 'Stay signed in',
      showCancelButton: true,
      customClass: { popup: 'gilded-popup gilded-alert-warning' },
      ...animation,
    });

    if (!confirmation.isConfirmed) return;

    await fetch('api/logout.php', { method: 'POST' });

    await Swal.fire({
      icon: 'success',
      title: 'Signed out safely',
      text: 'See you at your next appointment.',
      confirmButtonText: 'Back to sign in',
      customClass: { popup: 'gilded-popup gilded-alert-success' },
      ...animation,
    });

    window.location.href = 'login.php';
  });
}

/* --------------------------------------------------------------------------
   CLIENT: booking form
   -------------------------------------------------------------------------- */
const bookForm = document.getElementById('bookForm');
if (bookForm) {
  const dateAvailability = document.getElementById('dateAvailability');
  const calendarDays = document.getElementById('calendarDays');
  const calendarMonth = document.getElementById('calendarMonth');
  const bookingDate = document.getElementById('bookDate');
  let calendarCursor = new Date();
  let calendarRequest = 0;
  const calendarMonthFormat = new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric' });
  function localDateKey(year, month, day) {
    return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
  }
  function renderCalendar(dates = {}) {
    const year = calendarCursor.getFullYear();
    const month = calendarCursor.getMonth();
    calendarMonth.textContent = calendarMonthFormat.format(calendarCursor);
    calendarDays.replaceChildren();
    const offset = new Date(year, month, 1).getDay();
    const count = new Date(year, month + 1, 0).getDate();
    for (let blank = 0; blank < offset; blank++) {
      const spacer = document.createElement('span');
      spacer.className = 'calendar-day-spacer';
      spacer.setAttribute('aria-hidden', 'true');
      calendarDays.append(spacer);
    }
    for (let day = 1; day <= count; day++) {
      const key = localDateKey(year, month, day);
      const status = dates[key];
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'calendar-day';
      button.textContent = String(day);
      if (!status) {
        button.classList.add('calendar-day-disabled');
        button.disabled = true;
        button.setAttribute('aria-label', `${day}, availability not checked`);
      } else if (status.closed) {
        button.classList.add('calendar-day-closed');
        button.disabled = true;
        const dayOfWeek = new Date(year, month, day).getDay();
        if (dayOfWeek === 0) button.classList.add('calendar-day-sunday');
        else if (dayOfWeek === 6) button.classList.add('calendar-day-saturday');
        if (status.holiday) {
          button.classList.add('calendar-day-holiday');
          button.dataset.closedReason = `${status.holiday} — Shop closed`;
          button.title = button.dataset.closedReason;
          button.setAttribute('aria-label', `${day}, ${status.holiday}, shop closed`);
        } else {
          button.dataset.closedReason = 'Sunday — Shop closed';
          button.title = button.dataset.closedReason;
          button.setAttribute('aria-label', `${day}, Sunday, shop closed`);
        }
      } else if (status.available) {
        button.classList.add('calendar-day-open');
        button.setAttribute('aria-label', `${day}, available, earliest time ${status.time}`);
        button.addEventListener('click', () => {
          bookingDate.value = key;
          calendarDays.querySelectorAll('.calendar-day').forEach((item) => item.classList.toggle('calendar-day-selected', item === button));
          dateAvailability.textContent = `Available. Earliest opening: ${status.time}.`;
          dateAvailability.dataset.available = 'true';
        });
      } else {
        button.classList.add('calendar-day-full');
        button.disabled = true;
        button.setAttribute('aria-label', `${day}, fully booked`);
      }
      if (bookingDate.value === key) button.classList.add('calendar-day-selected');
      calendarDays.append(button);
    }
  }
  async function refreshCalendar() {
    const requestId = ++calendarRequest;
    const barber = document.getElementById('bookBarber').value;
    const service = document.getElementById('bookService').value;
    renderCalendar();
    if (!barber || !service) {
      dateAvailability.textContent = 'Choose a barber and service to see availability.';
      dateAvailability.dataset.available = '';
      return;
    }
    dateAvailability.textContent = 'Loading this month’s availability…';
    dateAvailability.dataset.available = '';
    try {
      const month = `${calendarCursor.getFullYear()}-${String(calendarCursor.getMonth() + 1).padStart(2, '0')}`;
      const query = new URLSearchParams({ action: 'calendar', month, barber_id: barber, service_id: service });
      const result = await apiCall(`api/appointments.php?${query}`, 'GET');
      if (requestId !== calendarRequest) return;
      renderCalendar(result.dates);
      const selected = result.dates[bookingDate.value];
      if (selected?.available) {
        dateAvailability.textContent = `Selected date is available. Earliest opening: ${selected.time}.`;
        dateAvailability.dataset.available = 'true';
      } else if (bookingDate.value && bookingDate.value.slice(0, 7) !== month) {
        dateAvailability.textContent = `Selected date: ${bookingDate.value}. You can choose another available date from this month.`;
        dateAvailability.dataset.available = 'true';
      } else {
        bookingDate.value = '';
        dateAvailability.textContent = 'Green dates are available, red dates are fully booked, and gray dates are holidays or Sundays.';
        dateAvailability.dataset.available = '';
      }
      dateAvailability.classList.remove('availability-unavailable');
    } catch (error) {
      if (requestId !== calendarRequest) return;
      dateAvailability.textContent = error.message;
      dateAvailability.dataset.available = '';
    }
  }
  document.getElementById('calendarPrevious').addEventListener('click', () => {
    calendarCursor = new Date(calendarCursor.getFullYear(), calendarCursor.getMonth() - 1, 1);
    refreshCalendar();
  });
  document.getElementById('calendarNext').addEventListener('click', () => {
    calendarCursor = new Date(calendarCursor.getFullYear(), calendarCursor.getMonth() + 1, 1);
    refreshCalendar();
  });
  ['bookBarber', 'bookService'].forEach((id) => {
    document.getElementById(id).addEventListener('change', () => {
      bookingDate.value = '';
      refreshCalendar();
    });
  });
  renderCalendar();
  refreshCalendar();

  bookForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('bookSubmitBtn');
    const label = document.getElementById('bookSubmitLabel');
    if (!document.getElementById('bookBarber').value) {
      document.getElementById('barberPickerError').textContent = 'Choose a barber before requesting your schedule.';
      document.getElementById('openBarberPicker').click();
      return;
    }
    if (dateAvailability.dataset.available !== 'true') {
      dateAvailability.textContent = bookingDate.value ? 'That date is no longer available. Choose a green date.' : 'Choose a green available date from the calendar.';
      return;
    }

    const payload = {
      service_id: document.getElementById('bookService').value,
      barber_id: document.getElementById('bookBarber').value,
      date: document.getElementById('bookDate').value,
      notes: document.getElementById('bookNotes').value,
    };

    btn.classList.add('loading');
    btn.disabled = true;
    label.textContent = 'Booking...';

    try {
      const result = await apiCall('api/appointments.php', 'POST', payload);
      await Swal.fire({
        icon: 'success',
        title: 'Booking request received',
        text: result.message,
        confirmButtonText: 'Nice',
        customClass: { popup: 'gilded-popup gilded-alert-success' },
        ...animation,
      });
      window.location.reload();
    } catch (err) {
      btn.classList.remove('loading');
      btn.disabled = false;
      label.textContent = 'Request Schedule';
      Swal.fire({
        icon: 'error',
        title: 'Could not book that',
        text: err.message,
        customClass: { popup: 'gilded-popup gilded-alert-warning' },
        ...animation,
      });
    }
  });
}

/* --------------------------------------------------------------------------
   ADMIN: appointment status actions
   -------------------------------------------------------------------------- */
document.querySelectorAll('[data-appt-action]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const id = btn.dataset.id;
    const status = btn.dataset.apptAction;
    const verbs = { confirmed: 'confirm', completed: 'mark as completed', cancelled: 'cancel' };

    const confirmation = await Swal.fire({
      icon: 'question',
      title: `${verbs[status][0].toUpperCase()}${verbs[status].slice(1)} this appointment?`,
      showCancelButton: true,
      confirmButtonText: 'Yes, do it',
      cancelButtonText: 'Never mind',
      customClass: { popup: 'gilded-popup' },
      ...animation,
    });
    if (!confirmation.isConfirmed) return;

    try {
      await apiCall('api/appointments.php', 'PATCH', { id: Number(id), status });
      showMiniToast('Appointment updated.');
      window.location.reload();
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'Error', text: err.message, customClass: { popup: 'gilded-popup' } });
    }
  });
});

/* --------------------------------------------------------------------------
   ADMIN: appointment table filter chips
   -------------------------------------------------------------------------- */
document.querySelectorAll('.chip[data-filter]').forEach((chip) => {
  chip.addEventListener('click', () => {
    document.querySelectorAll('.chip[data-filter]').forEach((c) => c.classList.remove('active'));
    chip.classList.add('active');
    const filter = chip.dataset.filter;
    const today = document.querySelector('[data-view="appointments"][data-today]')?.dataset.today || '';
    document.querySelectorAll('#apptTable tbody tr[data-status]').forEach((row) => {
      const status = row.dataset.status;
      const date = row.dataset.date || '';
      const matches = filter === 'all'
        || (filter === 'today' && date === today && status !== 'cancelled')
        || (filter === 'upcoming' && date > today && ['pending', 'confirmed'].includes(status))
        || status === filter;
      row.style.display = matches ? '' : 'none';
    });
  });
});

/* --------------------------------------------------------------------------
   ADMIN: barbers — add + toggle active
   -------------------------------------------------------------------------- */
const addBarberBtn = document.getElementById('addBarberBtn');
if (addBarberBtn) {
  addBarberBtn.addEventListener('click', async () => {
    let previewUrl;
    await Swal.fire({
      title: 'Add a Barber',
      width: 680,
      customClass: { popup: 'gilded-popup service-editor' },
      html: `<p class="service-editor-intro">Add a member to your shop team. Clients will see their name, short bio and photo when booking.</p>
        <form id="serviceEditorForm" class="service-editor-form">
          <label class="service-photo-picker" for="serviceImage">
            <img id="servicePhotoPreview" alt="Barber photo preview" hidden>
            <span id="servicePhotoHint"><span class="service-photo-icon" aria-hidden="true">&#128247; +</span><strong>Add barber photo</strong><small>JPG, PNG or WebP · Up to 2 MB · Optional</small></span>
            <input id="serviceImage" name="image" type="file" accept="image/jpeg,image/png,image/webp">
          </label>
          <label class="service-editor-field">Full name <span>Required</span>
            <input id="serviceName" name="name" placeholder="e.g. Juan Reyes" required maxlength="120">
          </label>
          <label class="service-editor-field">Short bio (optional)
            <textarea name="bio" placeholder="Tell clients about this barber and their experience" rows="3" maxlength="1000"></textarea>
          </label>
          <p class="service-editor-note">The barber will be active and available for booking immediately.</p>
        </form>`,
      focusConfirm: false,
      showCancelButton: true,
      showLoaderOnConfirm: true,
      confirmButtonText: 'Add Barber',
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: () => {
        const input = document.getElementById('serviceImage');
        document.getElementById('serviceEditorForm').addEventListener('submit', (event) => { event.preventDefault(); Swal.clickConfirm(); });
        input.addEventListener('change', () => {
          if (previewUrl) URL.revokeObjectURL(previewUrl);
          const file = input.files[0];
          const preview = document.getElementById('servicePhotoPreview');
          preview.hidden = true;
          document.getElementById('servicePhotoHint').hidden = false;
          if (!file) return;
          if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
            input.value = '';
            Swal.showValidationMessage('Choose a JPG, PNG or WebP image up to 2 MB.');
            return;
          }
          Swal.resetValidationMessage();
          previewUrl = URL.createObjectURL(file);
          preview.src = previewUrl;
          preview.hidden = false;
          document.getElementById('servicePhotoHint').hidden = true;
        });
      },
      didClose: () => { if (previewUrl) URL.revokeObjectURL(previewUrl); },
      preConfirm: async () => {
        const form = document.getElementById('serviceEditorForm');
        if (!form.reportValidity()) return false;
        const payload = new FormData(form);
        const name = String(payload.get('name')).trim();
        if (!name) { Swal.showValidationMessage('Enter a full name.'); return false; }
        payload.set('name', name);
        try {
          const response = await fetch('api/barbers.php', { method: 'POST', body: payload });
          const data = await response.json();
          if (!response.ok || !data.ok) throw new Error(data.message || 'Could not save the barber.');
          return data;
        } catch (error) {
          Swal.showValidationMessage(error.message);
          return false;
        }
      },
      ...animation,
    }).then((result) => {
      if (!result.isConfirmed) return;
      sessionStorage.setItem('adminRefreshView', 'barbers');
      window.location.reload();
    });
  });
}
document.querySelectorAll('.barber-edit').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const barber = {
      id: btn.dataset.id,
      name: btn.dataset.name || '',
      bio: btn.dataset.bio || '',
      photo: btn.dataset.photo || '',
      active: btn.dataset.active === '1',
    };
    let previewUrl;
    await Swal.fire({
      title: 'Edit Barber',
      width: 680,
      customClass: { popup: 'gilded-popup service-editor barber-edit-modal' },
      html: `<p class="service-editor-intro">Update this barber’s profile information and photo.</p>
        <form id="editBarberForm" class="service-editor-form">
          <label class="service-photo-picker" for="editBarberImage">
            <img id="editBarberPhotoPreview" alt="Barber photo preview" ${barber.photo ? `src="${escapeHtml(barber.photo)}"` : ''} ${barber.photo ? '' : 'hidden'}>
            <span id="editBarberPhotoHint" ${barber.photo ? 'hidden' : ''}><span class="service-photo-icon" aria-hidden="true">&#128247; +</span><strong>Choose a replacement photo</strong><small>JPG, PNG or WebP · Up to 2 MB · Optional</small></span>
            <input id="editBarberImage" name="image" type="file" accept="image/jpeg,image/png,image/webp">
          </label>
          <label class="service-editor-field">Full name <span>Required</span>
            <input name="name" value="${escapeHtml(barber.name)}" required maxlength="120">
          </label>
          <label class="service-editor-field">Short bio (optional)
            <textarea name="bio" rows="3" maxlength="1000">${escapeHtml(barber.bio)}</textarea>
          </label>
          <input type="hidden" name="active" id="editBarberActive" value="${barber.active ? '1' : '0'}">
          <div class="barber-editor-actions">
            <div><strong>Availability</strong><small id="editBarberAvailabilityNote">${barber.active ? 'This barber is available for appointments.' : 'This barber is off the floor.'}</small><button type="button" class="mini-btn" id="editBarberAvailability" aria-pressed="${barber.active}">${barber.active ? 'Send off floor' : 'Bring back'}</button></div>
            <div><strong>Account password</strong><small>Only set a new password if it needs to change.</small><button type="button" class="mini-btn" id="editBarberPasswordToggle" aria-expanded="false">Set password</button></div>
          </div>
          <div id="editBarberPasswordFields" class="barber-password-fields" hidden>
            <label class="service-editor-field">New password
              <input id="editBarberNewPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password">
            </label>
            <label class="service-editor-field">Confirm password
              <input id="editBarberConfirmPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password">
            </label>
            <small>Use at least 8 characters with uppercase, lowercase, and a number.</small>
          </div>
        </form>`,
      focusConfirm: false,
      showCancelButton: true,
      showLoaderOnConfirm: true,
      confirmButtonText: 'Save Changes',
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: () => {
        document.getElementById('editBarberForm').addEventListener('submit', (event) => { event.preventDefault(); Swal.clickConfirm(); });
        const activeInput = document.getElementById('editBarberActive');
        const availabilityButton = document.getElementById('editBarberAvailability');
        availabilityButton.addEventListener('click', () => {
          const active = activeInput.value !== '1';
          activeInput.value = active ? '1' : '0';
          availabilityButton.textContent = active ? 'Send off floor' : 'Bring back';
          availabilityButton.setAttribute('aria-pressed', String(active));
          document.getElementById('editBarberAvailabilityNote').textContent = active ? 'This barber is available for appointments.' : 'This barber will be off the floor after saving.';
        });
        document.getElementById('editBarberPasswordToggle').addEventListener('click', (event) => {
          const fields = document.getElementById('editBarberPasswordFields');
          fields.hidden = !fields.hidden;
          event.currentTarget.setAttribute('aria-expanded', String(!fields.hidden));
          event.currentTarget.textContent = fields.hidden ? 'Set password' : 'Hide password fields';
          if (!fields.hidden) document.getElementById('editBarberNewPassword').focus();
        });
        document.getElementById('editBarberImage').addEventListener('change', (event) => {
          if (previewUrl) URL.revokeObjectURL(previewUrl);
          const file = event.target.files[0];
          if (!file) return;
          if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
            event.target.value = '';
            Swal.showValidationMessage('Choose a JPG, PNG or WebP image up to 2 MB.');
            return;
          }
          Swal.resetValidationMessage();
          previewUrl = URL.createObjectURL(file);
          document.getElementById('editBarberPhotoPreview').src = previewUrl;
          document.getElementById('editBarberPhotoPreview').hidden = false;
          document.getElementById('editBarberPhotoHint').hidden = true;
        });
      },
      didClose: () => { if (previewUrl) URL.revokeObjectURL(previewUrl); },
      preConfirm: async () => {
        const form = document.getElementById('editBarberForm');
        if (!form.reportValidity()) return false;
        const payload = new FormData(form);
        payload.set('action', 'update');
        payload.set('id', barber.id);
        const password = document.getElementById('editBarberNewPassword').value;
        const confirmation = document.getElementById('editBarberConfirmPassword').value;
        if (password || confirmation) {
          if (password.length < 8 || new TextEncoder().encode(password).length > 72
            || !/[a-z]/.test(password) || !/[A-Z]/.test(password) || !/[0-9]/.test(password)) {
            Swal.showValidationMessage('Use at least 8 characters with uppercase, lowercase, and a number.');
            return false;
          }
          if (password !== confirmation) {
            Swal.showValidationMessage('The passwords do not match.');
            return false;
          }
        }
        try {
          const response = await fetch('api/barbers.php', { method: 'POST', body: payload });
          const data = await response.json();
          if (!response.ok || !data.ok) throw new Error(data.message || 'Could not update the barber.');
          if (password) {
            await apiCall('api/barbers.php', 'POST', {
              action: 'reset_password', id: Number(barber.id), password,
              token: document.getElementById('barberGrid').dataset.token,
            });
          }
          return data;
        } catch (error) {
          Swal.showValidationMessage(error.message);
          return false;
        }
      },
      ...animation,
    }).then((result) => {
      if (!result.isConfirmed) return;
      sessionStorage.setItem('adminRefreshView', 'barbers');
      window.location.reload();
    });
  });
});

/* --------------------------------------------------------------------------
   ADMIN: services — add + toggle active
   -------------------------------------------------------------------------- */
const addServiceBtn = document.getElementById('addServiceBtn');
const serviceCategoryFilters = document.querySelectorAll('[data-service-category-filter]');
serviceCategoryFilters.forEach((button) => {
  button.addEventListener('click', () => {
    const category = button.dataset.serviceCategoryFilter;
    serviceCategoryFilters.forEach((filter) => {
      const selected = filter === button;
      filter.classList.toggle('is-active', selected);
      filter.setAttribute('aria-pressed', selected ? 'true' : 'false');
    });
    document.querySelectorAll('#serviceTableBody tr[data-service-category]').forEach((row) => {
      row.hidden = row.dataset.serviceCategory !== category;
    });
    sessionStorage.setItem('adminServiceCategory', category);
    const hint = document.getElementById('serviceCategoryFilterHint');
    if (hint) hint.textContent = `Showing ${category} services`;
  });
});
const savedServiceCategory = sessionStorage.getItem('adminServiceCategory');
if (savedServiceCategory) {
  document.querySelector(`[data-service-category-filter="${savedServiceCategory}"]`)?.click();
}
const openServiceEditor = async (service = null) => {
    let previewUrl;
    const escapeServiceValue = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const editing = Boolean(service);
    const currentImage = service?.image_path || '';
    await Swal.fire({
      title: editing ? 'Edit Service' : 'Add a Service',
      width: 680,
      customClass: { popup: 'gilded-popup service-editor' },
      html: `<p class="service-editor-intro">${editing ? 'Update the service details and photo clients see when booking.' : 'Create a service for your shop menu. Clients will see these details when booking.'}</p>
        <form id="serviceEditorForm" class="service-editor-form">
          <label class="service-photo-picker" for="serviceImage">
            <img id="servicePhotoPreview" alt="Service photo preview" ${currentImage ? `src="${escapeServiceValue(currentImage)}"` : ''} ${currentImage ? '' : 'hidden'}>
            <span id="servicePhotoHint" ${currentImage ? 'hidden' : ''}><span class="service-photo-icon" aria-hidden="true">&#128247; +</span><strong>${currentImage ? 'Change service photo' : 'Add service photo'}</strong><small>JPG, PNG or WebP · Up to 2 MB · Optional</small></span>
            <input id="serviceImage" name="image" type="file" accept="image/jpeg,image/png,image/webp">
          </label>
          ${currentImage ? '<label class="service-editor-note"><input type="checkbox" name="remove_image" value="1"> Remove current photo</label>' : ''}
          <label class="service-editor-field">Service name <span>Required</span>
            <input id="serviceName" name="name" value="${escapeServiceValue(service?.name)}" placeholder="e.g. Classic Haircut" required maxlength="120">
          </label>
          <label class="service-editor-field">Category <span>Required</span>
            <select name="category" required><option value="Kids" ${service?.category === 'Kids' ? 'selected' : ''}>Kids</option><option value="Teenager" ${service?.category === 'Teenager' ? 'selected' : ''}>Teenager</option><option value="Adult" ${!service || service?.category === 'Adult' ? 'selected' : ''}>Adult</option></select>
          </label>
          <label class="service-editor-field">Description
            <textarea name="description" placeholder="Describe what is included in this service" rows="3" maxlength="1000">${escapeServiceValue(service?.description)}</textarea>
          </label>
          <div class="service-editor-row">
            <label class="service-editor-field">Price (PHP) <span>Required</span><input name="price" type="number" min="1" step="1" value="${escapeServiceValue(service?.price)}" placeholder="250" required></label>
            <label class="service-editor-field">Duration (minutes) <span>Required</span><input name="duration_minutes" type="number" min="1" step="1" value="${escapeServiceValue(service?.duration_minutes)}" placeholder="30" required></label>
          </div>
          ${editing ? '' : '<p class="service-editor-note">The service will be active and available for booking immediately.</p>'}
        </form>`,
      focusConfirm: false,
      showCancelButton: true,
      showLoaderOnConfirm: true,
      confirmButtonText: editing ? 'Save Changes' : 'Add Service',
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: () => {
        const input = document.getElementById('serviceImage');
        document.getElementById('serviceEditorForm').addEventListener('submit', (event) => { event.preventDefault(); Swal.clickConfirm(); });
        input.addEventListener('change', () => {
          if (previewUrl) URL.revokeObjectURL(previewUrl);
          const file = input.files[0];
          const preview = document.getElementById('servicePhotoPreview');
          preview.hidden = !preview.src;
          document.getElementById('servicePhotoHint').hidden = Boolean(preview.src);
          if (!file) return;
          if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
            input.value = '';
            Swal.showValidationMessage('Choose a JPG, PNG or WebP image up to 2 MB.');
            return;
          }
          Swal.resetValidationMessage();
          previewUrl = URL.createObjectURL(file);
          preview.src = previewUrl;
          preview.hidden = false;
          document.getElementById('servicePhotoHint').hidden = true;
        });
      },
      didClose: () => { if (previewUrl) URL.revokeObjectURL(previewUrl); },
      preConfirm: async () => {
        const form = document.getElementById('serviceEditorForm');
        if (!form.reportValidity()) return false;
        const payload = new FormData(form);
        payload.set('action', editing ? 'update' : 'create');
        if (editing) payload.set('id', String(service.id));
        const name = String(payload.get('name')).trim();
        if (!name) { Swal.showValidationMessage('Enter a service name.'); return false; }
        payload.set('name', name);
        try {
          const response = await fetch('api/services.php', { method: 'POST', body: payload });
          const data = await response.json();
          if (!response.ok || !data.ok) throw new Error(data.message || 'Could not save the service.');
          if (editing && (data.action !== 'update' || Number(data.id) !== Number(service.id))) {
            throw new Error('The service was not updated. Reopen it and try again.');
          }
          return data;
        } catch (error) {
          Swal.showValidationMessage(error.message);
          return false;
        }
      },
      ...animation,
    }).then((result) => {
      if (!result.isConfirmed) return;
      sessionStorage.setItem('adminRefreshView', 'services');
      sessionStorage.setItem('adminServiceCategory', result.value?.category || 'Adult');
      window.location.reload();
    });
};
if (addServiceBtn) addServiceBtn.addEventListener('click', () => openServiceEditor());
document.querySelectorAll('.service-edit').forEach((button) => {
  button.addEventListener('click', () => {
    try { openServiceEditor(JSON.parse(button.dataset.service)); }
    catch { Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load this service.', customClass: { popup: 'gilded-popup' } }); }
  });
});
document.querySelectorAll('.service-toggle').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const id = Number(btn.dataset.id);
    const currentlyActive = btn.dataset.active === '1';
    try {
      await apiCall('api/services.php', 'PATCH', { id, active: !currentlyActive });
      sessionStorage.setItem('adminRefreshView', 'services');
      window.location.reload();
    } catch (err) {
      Swal.fire({ icon: 'error', title: 'Error', text: err.message, customClass: { popup: 'gilded-popup' } });
    }
  });
});
document.querySelectorAll('.service-delete').forEach((button) => {
  button.addEventListener('click', async () => {
    const id = Number(button.dataset.id);
    const name = button.dataset.name || 'this service';
    const confirmation = await Swal.fire({
      icon: 'warning',
      title: 'Delete this service?',
      text: `“${name}” will be removed from the service list. This cannot be undone.`,
      showCancelButton: true,
      confirmButtonText: 'Delete service',
      cancelButtonText: 'Keep service',
      confirmButtonColor: '#a8443c',
      customClass: { popup: 'gilded-popup' },
      ...animation,
    });
    if (!confirmation.isConfirmed) return;

    try {
      await apiCall('api/services.php', 'DELETE', { id });
      sessionStorage.setItem('adminRefreshView', 'services');
      window.location.reload();
    } catch (error) {
      Swal.fire({ icon: 'error', title: 'Could not delete service', text: error.message, customClass: { popup: 'gilded-popup' }, ...animation });
    }
  });
});

/* Client account editing */
function profilePasswordError(current, password, confirmation) {
  if (!current) return 'Enter your current password.';
  if (current.includes('\0') || password.includes('\0')) return 'Passwords cannot contain null characters.';
  if (Array.from(password).length < 8) return 'Use at least 8 characters.';
  if (new TextEncoder().encode(password).length > 72) return 'That password is too long. Please use a shorter one.';
  if (!/[a-z]/.test(password) || !/[A-Z]/.test(password) || !/[0-9]/.test(password)) return 'Include an uppercase letter, a lowercase letter, and a number.';
  if (password !== confirmation) return 'The new passwords do not match.';
  if (password === current) return 'Choose a password different from your current password.';
  return '';
}
document.querySelectorAll('[data-profile-password]').forEach((toggle) => {
  toggle.addEventListener('click', () => {
    const input = document.getElementById(toggle.dataset.profilePassword);
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(visible));
    toggle.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
  });
});
document.querySelectorAll('[data-profile-action]').forEach((form) => {
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const feedback = form.querySelector('.profile-feedback');
    const button = form.querySelector('[type="submit"]');
    if (button.disabled) return;
    const payload = Object.fromEntries(new FormData(form));
    payload.action = form.dataset.profileAction;
    payload.token = document.getElementById('clientProfile').dataset.token;
    feedback.textContent = '';
    const validationError = payload.action === 'password' ? profilePasswordError(payload.current_password, payload.new_password, payload.confirm_password) : '';
    if (validationError) { feedback.textContent = validationError; feedback.dataset.state = 'error'; return; }
    const label = button.textContent;
    button.disabled = true;
    button.textContent = 'Saving...';
    form.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch('api/profile.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
      let result;
      try { result = await response.json(); } catch { throw new Error('Unexpected server response. Refresh the page and try again.'); }
      if (!response.ok || !result?.ok) throw new Error(result?.message || 'Could not save your changes. Please try again.');
      feedback.dataset.state = 'success';
      feedback.textContent = result.message;
      if (payload.action === 'details') {
        document.getElementById('profileHeading').textContent = result.display_name;
        document.getElementById('profileMonogram').textContent = Array.from(result.display_name)[0].toUpperCase();
        document.querySelector('.topbar-title .accent').textContent = result.display_name;
      } else {
        form.reset();

        document.getElementById('profilePasswordHint').textContent = '';
        document.getElementById('profileConfirmPassword').setCustomValidity('');
        form.querySelectorAll('[data-profile-password]').forEach((toggle) => {
          document.getElementById(toggle.dataset.profilePassword).type = 'password';
          toggle.setAttribute('aria-pressed', 'false');
          toggle.setAttribute('aria-label', 'Show password');
        });
      }
    } catch (error) {
      feedback.dataset.state = 'error';
      feedback.textContent = error instanceof TypeError ? 'Could not reach the server. Check your connection and try again.' : error.message;
    } finally { button.disabled = false; button.textContent = label; form.removeAttribute('aria-busy'); }
  });
});


const profilePhotoButton = document.getElementById('profilePhotoButton');
if (profilePhotoButton) {
  const input = document.getElementById('profilePhotoInput');
  const feedback = document.getElementById('profilePhotoFeedback');
  let photoFeedbackTimer;
  profilePhotoButton.addEventListener('click', () => input.click());
  input.addEventListener('change', async () => {
    const file = input.files[0];
    if (!file) return;
    clearTimeout(photoFeedbackTimer);
    feedback.dataset.state = 'error';
    if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
      feedback.textContent = 'Choose a JPG, PNG or WebP photo up to 2 MB.';
      input.value = '';
      return;
    }
    const payload = new FormData();
    payload.set('action', 'photo');
    payload.set('token', document.getElementById('clientProfile').dataset.token);
    payload.set('image', file);
    profilePhotoButton.disabled = true;
    profilePhotoButton.setAttribute('aria-busy', 'true');
    feedback.textContent = 'Uploading photo...';
    try {
      const response = await fetch('api/profile.php', { method: 'POST', body: payload });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Could not upload photo.');
      const photo = document.getElementById('profilePhoto');
      photo.src = result.image_path;
      photo.hidden = false;
      document.getElementById('profileMonogram').hidden = true;
      feedback.dataset.state = 'success';
      feedback.textContent = result.message;
      photoFeedbackTimer = setTimeout(() => { feedback.textContent = ''; }, 4000);
    } catch (error) {
      feedback.dataset.state = 'error';
      feedback.textContent = error instanceof TypeError ? 'Could not connect. Please try again.' : 'Upload failed. ' + error.message;
    } finally {
      profilePhotoButton.disabled = false;
      profilePhotoButton.removeAttribute('aria-busy');
      input.value = '';
    }
  });
}

const viewVisitHistory = document.getElementById('viewVisitHistory');
if (viewVisitHistory) {
  viewVisitHistory.addEventListener('click', () => {
    const history = document.getElementById('profileVisitHistory');
    history.hidden = !history.hidden;
    viewVisitHistory.setAttribute('aria-expanded', String(!history.hidden));
    viewVisitHistory.textContent = history.hidden ? 'View history' : 'Hide history';
  });
}
