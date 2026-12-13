(() => {
  const dialog = document.getElementById('barberPickerDialog');
  const trigger = document.getElementById('openBarberPicker');
  if (!dialog || !trigger) return;
  const input = document.getElementById('bookBarber');
  const options = [...dialog.querySelectorAll('[data-barber-id]')];
  trigger.addEventListener('click', () => {
    if (!dialog.open) dialog.showModal();
    (options.find((card) => card.dataset.barberId === input.value) || options[0] || document.getElementById('closeBarberPicker')).focus();
  });
  document.getElementById('closeBarberPicker').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => {
    if (event.target !== dialog) return;
    const bounds = dialog.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
  });
  dialog.addEventListener('close', () => trigger.focus({preventScroll: true}));
  for (const option of options) {
    option.addEventListener('click', () => {
      input.value = option.dataset.barberId;
      for (const card of options) {
        const selected = card === option;
        card.setAttribute('aria-pressed', String(selected));
        card.classList.toggle('selected', selected);
        const label = card.querySelector('.barber-profile-select');
        label.firstChild.textContent = selected ? 'Selected ' : 'Select barber ';
        label.querySelector('span').textContent = selected ? '✓' : '+';
      }
      document.getElementById('selectedBarberName').textContent = option.dataset.barberName;
      document.getElementById('selectedBarberBio').textContent = option.dataset.barberBio;
      const photo = document.getElementById('selectedBarberPhoto');
      photo.hidden = !option.dataset.barberPhoto;
      if (option.dataset.barberPhoto) photo.src = option.dataset.barberPhoto;
      else photo.removeAttribute('src');
      document.getElementById('barberPickerPlaceholder').hidden = Boolean(option.dataset.barberPhoto);
      document.getElementById('barberPickerAction').textContent = 'Change ↗';
      document.getElementById('barberPickerError').textContent = '';
      trigger.classList.add('has-selection');
      trigger.setAttribute('aria-label', `Selected barber: ${option.dataset.barberName}. Change barber`);
      input.dispatchEvent(new Event('change', {bubbles: true}));
      dialog.close();
    });
    option.addEventListener('keydown', (event) => {
      const index = options.indexOf(option);
      let next;
      if (event.key === 'ArrowRight' || event.key === 'ArrowDown') next = (index + 1) % options.length;
      if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = (index + options.length - 1) % options.length;
      if (event.key === 'Home') next = 0;
      if (event.key === 'End') next = options.length - 1;
      if (next !== undefined) { event.preventDefault(); options[next].focus(); }
    });
  }
  document.getElementById('bookForm')?.addEventListener('reset', () => {
    input.value = '';
    for (const option of options) { option.classList.remove('selected'); option.setAttribute('aria-pressed', 'false'); const label = option.querySelector('.barber-profile-select'); label.firstChild.textContent = 'Select barber '; label.querySelector('span').textContent = '+'; }
    document.getElementById('selectedBarberName').textContent = 'Meet your barber';
    document.getElementById('selectedBarberBio').textContent = 'Browse the team and choose your chair.';
    document.getElementById('selectedBarberPhoto').hidden = true;
    document.getElementById('barberPickerPlaceholder').hidden = false;
    document.getElementById('barberPickerAction').textContent = 'Choose ↗';
    trigger.classList.remove('has-selection');
    trigger.removeAttribute('aria-label');
  });
})();
