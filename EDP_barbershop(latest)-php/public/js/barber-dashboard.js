(() => {
  function showView(view) {
    document.querySelectorAll('[data-barber-section]').forEach((section) => section.classList.toggle('hidden', section.dataset.barberSection !== view));
    document.querySelectorAll('.dash-nav [data-barber-view]').forEach((button) => {
      const selected = button.dataset.barberView === view;
      button.classList.toggle('active', selected);
      if (selected) button.setAttribute('aria-current', 'page');
      else button.removeAttribute('aria-current');
    });
    document.querySelector('.dash-body')?.scrollTo({top: 0, behavior: 'smooth'});
  }
  document.querySelectorAll('[data-barber-view]').forEach((button) => button.addEventListener('click', () => showView(button.dataset.barberView)));
  if (sessionStorage.getItem('barberCompletedVisit') === 'yes') {
    sessionStorage.removeItem('barberCompletedVisit');
    showView('appointments');
    document.getElementById('barberCompletionFeedback').textContent = 'Visit completed. The admin dashboard and client visit history have been updated.';
  }
  let completing = false;
  document.querySelectorAll('[data-complete-appointment]').forEach((button) => button.addEventListener('click', async () => {
    if (completing || !window.confirm(`Mark ${button.dataset.clientName}'s visit as completed?`)) return;
    completing = true;
    const feedback = document.getElementById('barberCompletionFeedback');
    feedback.textContent = '';
    document.querySelectorAll('[data-complete-appointment]').forEach((item) => { item.disabled = true; });
    button.textContent = 'Saving...';
    try {
      const response = await fetch('api/appointments.php', {
        method: 'PATCH', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({id: Number(button.dataset.completeAppointment), status: 'completed', token: document.getElementById('barberWorkspace').dataset.actionToken}),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Could not complete this visit. Please try again.');
      sessionStorage.setItem('barberCompletedVisit', 'yes');
      window.location.reload();
    } catch (error) {
      feedback.textContent = error.message;
      button.textContent = 'Mark complete';
      document.querySelectorAll('[data-complete-appointment]').forEach((item) => { item.disabled = false; });
      completing = false;
    }
  }));
  document.getElementById('barberStatusFilter').addEventListener('change', (event) => {
    let visible = 0;
    document.querySelectorAll('[data-booking-status]').forEach((row) => {
      row.hidden = event.target.value !== 'all' && row.dataset.bookingStatus !== event.target.value;
      if (!row.hidden) visible++;
    });
    document.getElementById('barberAppointmentsEmpty').hidden = visible > 0;
  });
  document.getElementById('barberLogout').addEventListener('click', async function () {
    const button = this;
    const confirmation = await Swal.fire({
      icon: 'warning',
      title: 'Sign out?',
      text: 'You will need to sign in again to manage your account.',
      confirmButtonText: 'Yes, sign out',
      cancelButtonText: 'Stay signed in',
      showCancelButton: true,
      customClass: { popup: 'gilded-popup gilded-alert-warning' },
      showClass: { popup: 'swal2-show gilded-alert-enter', backdrop: 'swal2-backdrop-show gilded-backdrop-enter' },
      hideClass: { popup: 'swal2-hide gilded-alert-exit', backdrop: 'swal2-backdrop-hide' },
    });
    if (!confirmation.isConfirmed) return;

    button.disabled = true;
    const feedback = document.getElementById('barberFeedback');
    feedback.textContent = '';
    try {
      const response = await fetch('api/logout.php', {method: 'POST'});
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'Sign out failed. Please try again.');
      await Swal.fire({
        icon: 'success',
        title: 'Signed out safely',
        text: 'See you at your next appointment.',
        confirmButtonText: 'Back to sign in',
        customClass: { popup: 'gilded-popup gilded-alert-success' },
        showClass: { popup: 'swal2-show gilded-alert-enter', backdrop: 'swal2-backdrop-show gilded-backdrop-enter' },
        hideClass: { popup: 'swal2-hide gilded-alert-exit', backdrop: 'swal2-backdrop-hide' },
      });
      window.location.assign('login.php');
    } catch (error) {
      await Swal.fire({
        icon: 'error',
        title: 'Could not sign out',
        text: error.message || 'Please try again.',
        confirmButtonText: 'Try again',
        customClass: { popup: 'gilded-popup gilded-alert-error' },
        showClass: { popup: 'swal2-show gilded-alert-enter', backdrop: 'swal2-backdrop-show gilded-backdrop-enter' },
        hideClass: { popup: 'swal2-hide gilded-alert-exit', backdrop: 'swal2-backdrop-hide' },
      });
      button.disabled = false;
    }
  });
})();
