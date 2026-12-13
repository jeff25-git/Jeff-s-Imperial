const loginForm = document.getElementById('loginForm');
const signupForm = document.getElementById('signupForm');
const messageArea = document.getElementById('messageArea');

function setMessage(text = '', kind = '') {
  messageArea.textContent = text;
  messageArea.className = `message-area ${kind}`;
}

function showError(message, title = 'Sign-in unsuccessful') {
  setMessage(message, 'error');
  if (typeof Swal === 'undefined') return;
  Swal.fire({
    icon: 'error', title, text: message, confirmButtonText: 'Try again', buttonsStyling: false,
    showClass: { popup: 'swal2-show gilded-alert-enter', backdrop: 'swal2-backdrop-show gilded-backdrop-enter' },
    hideClass: { popup: 'swal2-hide gilded-alert-exit', backdrop: 'swal2-backdrop-hide' },
    customClass: { popup: 'gilded-popup shadow-lg gilded-alert-error', confirmButton: 'btn btn-warning px-4 py-2 fw-semibold' },
  });
}

function switchView(view) {
  const signingIn = view === 'signin';
  document.getElementById('signinView').classList.toggle('hidden', !signingIn);
  document.getElementById('signupView').classList.toggle('hidden', view !== 'signup');
  document.getElementById('resetView').classList.toggle('hidden', view !== 'reset');
  document.querySelectorAll('[data-auth-view]').forEach((button) => {
    const selected = button.dataset.authView === view;
    button.classList.toggle('active', selected);
    if (button.classList.contains('auth-tab')) button.setAttribute('aria-selected', String(selected));
  });
  setMessage();
}

function setLoading(button, label, loading, busyText) {
  button.disabled = loading;
  button.classList.toggle('loading', loading);
  label.textContent = loading ? busyText : button.dataset.defaultLabel;
}

function welcome(user) {
  const destination = user.role === 'barber' ? 'barber-dashboard.php' : 'dashboard.php';
  if (typeof Swal === 'undefined') return window.location.assign(destination);
  Swal.fire({ icon: 'success', title: `Welcome, ${user.role === 'admin' ? 'Admin' : user.display_name}!`, text: user.role === 'admin' ? 'The shop floor is ready.' : 'Your dashboard is ready.', confirmButtonText: "Let's go", buttonsStyling: false, customClass: { popup: 'gilded-popup shadow-lg', confirmButton: 'btn btn-warning px-4 py-2 fw-semibold' } }).then(() => window.location.assign(destination));
}

async function send(url, payload, button, label, busyText, redirectOnSuccess = true, errorTitle = 'Sign-in unsuccessful') {
  setLoading(button, label, true, busyText);
  try {
    const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    const data = await response.json();
    if (!response.ok || !data.ok) throw new Error(data.message || 'Please try again.');
    setMessage(data.message, 'success');
    if (redirectOnSuccess) welcome(data.user);
  } catch (error) { showError(error.message || 'Could not reach the server. Please try again.', errorTitle); }
  finally { setLoading(button, label, false, busyText); }
}

document.querySelectorAll('[data-auth-view]').forEach((button) => button.addEventListener('click', () => switchView(button.dataset.authView)));
document.querySelectorAll('[data-toggle-password]').forEach((button) => button.addEventListener('click', () => {
  const input = document.getElementById(button.dataset.togglePassword);
  input.type = input.type === 'password' ? 'text' : 'password';
  button.textContent = input.type === 'password' ? 'SHOW' : 'HIDE';
}));

loginForm.addEventListener('submit', (event) => {
  event.preventDefault();
  const username = document.getElementById('username').value.trim();
  const password = document.getElementById('password').value;
  if (!username || !password) return showError('Please enter your username and password.');
  const button = document.getElementById('loginBtn'); button.dataset.defaultLabel ||= 'Sign In';
  send('api/login.php', { username, password, mode: 'asynchronous' }, button, document.getElementById('loginBtnLabel'), 'Signing in…');
});

signupForm.addEventListener('submit', (event) => {
  event.preventDefault();
  const display_name = document.getElementById('displayName').value.trim();
  const username = document.getElementById('signupUsername').value.trim();
  const password = document.getElementById('signupPassword').value;
  if (!display_name || !username || !password) return showError('Please complete all three fields.', 'Account details missing');
  const button = document.getElementById('signupBtn'); button.dataset.defaultLabel ||= 'Create My Account';
  send('api/signup.php', { display_name, username, password }, button, document.getElementById('signupBtnLabel'), 'Creating your account…');
});

document.getElementById('resetForm').addEventListener('submit', (event) => {
  event.preventDefault();
  const username = document.getElementById('resetUsername').value.trim();
  const display_name = document.getElementById('resetName').value.trim();
  const password = document.getElementById('resetPassword').value;
  if (!username || !display_name || !password) return showError('Please complete all three fields.', 'Account details missing');
  const button = document.getElementById('resetBtn'); button.dataset.defaultLabel ||= 'Update Password';
  send('api/forgot-password.php', { username, display_name, password }, button, document.getElementById('resetBtnLabel'), 'Updating password…', false);
});
