<?php
declare(strict_types=1);
session_start();
if (isset($_SESSION['user'])) { header('Location: dashboard.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>JEFF'S IMPERIAL — Welcome</title>
<link rel="stylesheet" href="css/styleeee.css?v=<?= filemtime(__DIR__ . '/css/styleeee.css') ?>">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head><body>
<div class="stage">
  <section class="brand-panel" aria-label="JEFF'S IMPERIAL">
    <div class="brand-mark"><div class="barber-pole" aria-hidden="true"></div><div class="brand-titles"><h1>JEFF'S<br><span>IMPERIAL</span></h1><p>Est. Fine Grooming</p></div></div>
    <p class="brand-copy">A private sanctuary for sharp cuts, good conversation, and the kind of confidence that stays with you after you leave the chair.</p>
    <div class="brand-footer" aria-label="Shop information">
      <div class="brand-info-item"><small>HOURS</small><strong>Mon–Sat</strong><span>8:00 AM – 6:00 PM</span></div>
      <a class="brand-info-item brand-location-link" href="https://www.google.com/maps/search/?api=1&amp;query=Jeff%27s%20Imperial%2C%20Rizal%2C%20Sogod%2C%20Southern%20Leyte" target="_blank" rel="noopener noreferrer" aria-label="Find Jeff's Imperial in Rizal, Sogod on Google Maps"><small>LOCATION</small><strong>Rizal, Sogod</strong><span>Southern Leyte</span><span class="map-action">Open in Google Maps ↗</span></a>
      <div class="brand-info-item brand-info-established"><small>EST.</small><strong>2026</strong></div>
    </div>
  </section>
  <section class="form-panel"><div class="login-card" id="loginContainer">
    <p class="login-eyebrow">JEFF'S IMPERIAL</p>
    <div class="auth-switch" role="tablist" aria-label="Account access"><button type="button" class="auth-tab active" data-auth-view="signin" role="tab" aria-selected="true">Sign in</button><button type="button" class="auth-tab" data-auth-view="signup" role="tab" aria-selected="false">Create account</button></div>
    <div id="signinView" class="auth-view"><h2>Sign In</h2><p class="sub">Your next fresh cut is only a few clicks away.</p>
      <form id="loginForm" novalidate><div class="field"><label for="username">Username</label><input type="text" id="username" placeholder="Your username" autocomplete="username" required></div><div class="field"><label for="password">Password</label><input type="password" id="password" placeholder="••••••••" autocomplete="current-password" required><button type="button" class="toggle-visibility" data-toggle-password="password">SHOW</button></div><button type="submit" class="btn-login" id="loginBtn"><span class="spinner"></span><span id="loginBtnLabel">Sign In</span></button></form>
      <p class="auth-helper">New around here? <button type="button" class="text-action" data-auth-view="signup">Create your client account</button> · <button type="button" class="text-action" data-auth-view="reset">Forgot password?</button></p><p class="admin-note">Shop team? Sign in with your admin or barber credentials above.</p>
    </div>
    <div id="signupView" class="auth-view hidden"><h2>Join the Chair</h2><p class="sub">Make a client account to book cuts and keep your appointments in one place.</p>
      <form id="signupForm" novalidate><div class="field"><label for="displayName">Your name</label><input type="text" id="displayName" placeholder="e.g. Jamie Cruz" autocomplete="name" required></div><div class="field"><label for="signupUsername">Choose a username</label><input type="text" id="signupUsername" placeholder="e.g. jamie.cruz" autocomplete="username" required></div><div class="field"><label for="signupPassword">Create a password</label><input type="password" id="signupPassword" placeholder="At least 6 characters" autocomplete="new-password" required><button type="button" class="toggle-visibility" data-toggle-password="signupPassword">SHOW</button></div><button type="submit" class="btn-login" id="signupBtn"><span class="spinner"></span><span id="signupBtnLabel">Create My Account</span></button></form>
      <p class="auth-helper">Already a member? <button type="button" class="text-action" data-auth-view="signin">Sign in instead</button></p>
    </div>
    <div id="resetView" class="auth-view hidden"><h2>Reset Password</h2><p class="sub">For client accounts, confirm the details you used when joining and choose a new password.</p>
      <form id="resetForm" novalidate><div class="field"><label for="resetUsername">Username</label><input type="text" id="resetUsername" placeholder="Your username" autocomplete="username" required></div><div class="field"><label for="resetName">Your name</label><input type="text" id="resetName" placeholder="Name on your account" autocomplete="name" required></div><div class="field"><label for="resetPassword">New password</label><input type="password" id="resetPassword" placeholder="At least 6 characters" autocomplete="new-password" required><button type="button" class="toggle-visibility" data-toggle-password="resetPassword">SHOW</button></div><button type="submit" class="btn-login" id="resetBtn"><span class="spinner"></span><span id="resetBtnLabel">Update Password</span></button></form>
      <p class="auth-helper"><button type="button" class="text-action" data-auth-view="signin">Back to sign in</button></p><p class="admin-note">This recovery option is for client accounts only.</p>
    </div><div class="message-area" id="messageArea" role="status" aria-live="polite"></div>
  </div></section>
</div><script src="js/login.js?v=<?= filemtime(__DIR__ . '/js/login.js') ?>"></script></body></html>
