<?php
require "config.php";

// If already logged in, go straight to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$captcha_code = captcha_generate();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - VisiTrack</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body>

<div class="auth-page">

    <!-- LEFT: form -->
    <main class="auth-main">
        <div class="auth-card">
            <a class="brand-logo" href="login.php">
                <svg class="logo-icon" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M32 6 L58 26 H50 V54 H14 V26 H6 Z" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round"/>
                    <circle cx="32" cy="34" r="6" fill="currentColor"/>
                    <path d="M22 48 c0 -8 20 -8 20 0" stroke="currentColor" stroke-width="3.5" fill="none" stroke-linecap="round"/>
                    <circle cx="47" cy="18" r="6" fill="#9B6BFF"/>
                </svg>
                <span class="brand-name">Visi<span>Track</span></span>
            </a>

            <header class="auth-head">
                <h1>Welcome Back</h1>
                <p>Sign in to continue to your account.</p>
            </header>

            <?php if (isset($_GET['verified'])): ?>
                <div class="msg success">Your email has been verified and your account has been created. You can now sign in.</div>
            <?php endif; ?>
            <?php if (isset($_GET['expired'])): ?>
                <div class="msg error"><?= ($_GET['expired'] === 'inactivity') ? 'Your session has expired due to inactivity. Please log in again.' : 'Your session has expired. Please log in again.' ?></div>
            <?php endif; ?>

            <div class="social-row">
                <button type="button" class="social-btn" onclick="socialNote('Google')">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09C6.22 6.86 8.87 4.75 12 4.75z"/></svg>
                    <span>Sign in with Google</span>
                </button>
                <button type="button" class="social-btn" onclick="socialNote('Facebook')">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="#1877F2" d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                    <span>Sign in with Facebook</span>
                </button>
            </div>
            <p class="social-note" id="socialNote" style="display:none;"></p>

            <div class="divider"><span>OR</span></div>

            <div class="msg error" id="formMsg" style="display:none;"></div>

            <form method="POST" id="loginForm" novalidate>
                <div class="field">
                    <label for="username">Username</label>
                    <div class="input-group">
                        <span class="icon-left">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/></svg>
                        </span>
                        <input type="text" id="username" name="username" placeholder="Enter your username" autocomplete="username">
                    </div>
                    <div class="field-error" id="usernameError"></div>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-group has-toggle">
                        <span class="icon-left">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        </span>
                        <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password">
                        <button type="button" class="input-toggle" id="togglePassword" aria-label="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>
                        </button>
                    </div>
                    <div class="field-error" id="passwordError"></div>
                </div>

                <div class="field-row">
                    <label class="remember"><input type="checkbox" id="remember"> Remember Me</label>
                    <a href="forgot_password.php" id="forgotLink" class="forgot-link" style="display:none;">Forgot Password?</a>
                </div>

                <div id="lockoutBanner" class="msg error" style="display:none;">
                    <span id="lockoutText"></span>
                    <strong id="lockoutTimer" style="display:block; font-size:18px; margin-top:4px;"></strong>
                </div>

                <div class="captcha-block">
                    <label for="captcha" class="sr-only">CAPTCHA verification</label>
                    <div class="captcha-row">
                        <div class="captcha-question" id="captchaQuestion"><?= captcha_html($captcha_code) ?></div>
                        <button type="button" class="captcha-refresh" id="captchaRefresh" title="New CAPTCHA" aria-label="New CAPTCHA">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>
                        </button>
                        <div class="input-group">
                        <span class="icon-left">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-8 9.5-4.5-2-8-4.5-8-9.5V6l8-3 8 3z"/><path d="m9 12 2 2 4-4"/></svg>
                        </span>
                        <input type="text" name="captcha" id="captcha" placeholder="Enter the characters shown" autocomplete="off" maxlength="6">
                    </div>
                    </div>
                </div>

                <button type="submit" class="auth-btn" id="loginBtn">Sign in</button>
            </form>

            <p class="auth-alt">Don't have an account? <a href="register.php">Sign up</a></p>
        </div>

        <div class="auth-footer">&copy; <?= date('Y') ?> VisiTrack</div>
    </main>

    <!-- RIGHT: branding panel -->
    <aside class="auth-brand">
        <a class="brand-logo" href="login.php">
            <svg class="logo-icon" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M32 6 L58 26 H50 V54 H14 V26 H6 Z" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round"/>
                <circle cx="32" cy="34" r="6" fill="currentColor"/>
                <path d="M22 48 c0 -8 20 -8 20 0" stroke="currentColor" stroke-width="3.5" fill="none" stroke-linecap="round"/>
                <circle cx="47" cy="18" r="6" fill="#9B6BFF"/>
            </svg>
            <span class="brand-name">Visi<span>Track</span></span>
        </a>

        <div class="brand-copy">
            <h2>Dormitory &amp; Apartment<br>Visitor Tracking System</h2>
            <p>Secure, organized, and convenient visitor management for your building.</p>
        </div>
    </aside>
</div>

<script>
const usernameInput = document.getElementById('username');
const passwordInput = document.getElementById('password');
const loginForm      = document.getElementById('loginForm');
const loginBtn        = document.getElementById('loginBtn');
const formMsg          = document.getElementById('formMsg');
const lockoutBanner  = document.getElementById('lockoutBanner');
const lockoutText     = document.getElementById('lockoutText');
const lockoutTimer   = document.getElementById('lockoutTimer');
const forgotLink     = document.getElementById('forgotLink');
const captchaInput   = document.getElementById('captcha');
const captchaQuestionEl = document.getElementById('captchaQuestion');
const rememberInput  = document.getElementById('remember');

let debounceHandle   = null;
let countdownHandle  = null;

// Social login is not configured yet (UI only).
function socialNote(provider) {
    const el = document.getElementById('socialNote');
    el.textContent = provider + ' sign-in is not configured yet.';
    el.style.display = 'block';
}

// Reveal the "Forgot Password?" link (subtle fade-in) once.
function showForgot() {
    if (!forgotLink || forgotLink.style.display === '') return;
    forgotLink.style.display = '';
    forgotLink.classList.add('reveal');
}

// ---------- Show/hide password ----------
const togglePassword = document.getElementById('togglePassword');
togglePassword.addEventListener('click', function() {
    const show = passwordInput.type === 'password';
    passwordInput.type = show ? 'text' : 'password';
    togglePassword.classList.toggle('showing', show);
});

// ---------- CAPTCHA ----------
function updateCaptcha(html) {
    if (html && captchaQuestionEl) {
        captchaQuestionEl.innerHTML = html;
        if (captchaInput) captchaInput.value = '';
    }
}
document.getElementById('captchaRefresh').addEventListener('click', function() {
    this.classList.remove('spin');
    void this.offsetWidth;
    this.classList.add('spin');
    fetch('captcha_refresh.php?_=' + Date.now(), { cache: 'no-store' })
        .then(function(res) { return res.json(); })
        .then(function(data) { updateCaptcha(data.html); });
});

// ---------- Countdown timer ----------
function startCountdown(seconds) {
    stopCountdown();
    let remaining = Math.max(0, Math.floor(seconds));
    renderCountdown(remaining);
    countdownHandle = setInterval(function () {
        remaining--;
        if (remaining <= 0) {
            stopCountdown();
            hideLockoutBanner();
            checkLockStatus();
            return;
        }
        renderCountdown(remaining);
    }, 1000);
}
function stopCountdown() {
    if (countdownHandle) { clearInterval(countdownHandle); countdownHandle = null; }
}
function renderCountdown(totalSeconds) {
    const m = Math.floor(totalSeconds / 60).toString().padStart(2, '0');
    const s = (totalSeconds % 60).toString().padStart(2, '0');
    lockoutTimer.textContent = m + ':' + s;
}
function showLockoutBanner(message, secondsRemaining) {
    lockoutText.textContent = message;
    lockoutBanner.style.display = 'block';
    loginBtn.disabled = true;
    loginBtn.style.opacity = '0.6';
    loginBtn.style.cursor = 'not-allowed';
    if (typeof secondsRemaining === 'number') { startCountdown(secondsRemaining); }
    else { lockoutTimer.textContent = ''; }
}
function hideLockoutBanner() {
    lockoutBanner.style.display = 'none';
    loginBtn.disabled = false;
    loginBtn.style.opacity = '';
    loginBtn.style.cursor = '';
}

// ---------- Real-time lockout check while typing username ----------
function checkLockStatus() {
    const username = usernameInput.value.trim();
    if (username === '') { hideLockoutBanner(); return; }
    fetch('login_pro.php?username=' + encodeURIComponent(username) + '&_=' + Date.now(), { method: 'GET', cache: 'no-store' })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.locked) { showLockoutBanner(data.message, data.seconds_remaining); }
            else { hideLockoutBanner(); }
            if (data.show_forgot) showForgot();
        })
        .catch(function () { /* silent */ });
}
usernameInput.addEventListener('input', function () {
    clearTimeout(debounceHandle);
    debounceHandle = setTimeout(checkLockStatus, 500);
});

// ---------- Submit via AJAX ----------
loginForm.addEventListener('submit', function (e) {
    e.preventDefault();

    const username = usernameInput.value.trim();
    const password = passwordInput.value;

    document.getElementById('usernameError').textContent = '';
    document.getElementById('passwordError').textContent = '';
    formMsg.style.display = 'none';

    let valid = true;
    if (username === '') { document.getElementById('usernameError').textContent = 'Username is required.'; valid = false; }
    if (password === '') { document.getElementById('passwordError').textContent = 'Password is required.'; valid = false; }
    if (captchaInput.value.trim() === '') {
        formMsg.textContent = 'Please enter the CAPTCHA code.';
        formMsg.style.display = 'block';
        valid = false;
    }
    if (!valid || loginBtn.disabled) return;

    loginBtn.disabled = true;
    const originalText = loginBtn.textContent;
    loginBtn.textContent = 'Signing in...';

    fetch('login_pro.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username: username, password: password, captcha: captchaInput.value.trim(), remember: rememberInput.checked })
    })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.status === 'otp_required') {
                loginBtn.textContent = 'Redirecting...';
                window.location.href = data.redirect;
                return;
            }
            if (data.status === 'success') {
                loginBtn.textContent = 'Success! Redirecting...';
                window.location.href = data.redirect || 'dashboard.php';
                return;
            }
            if (data.captcha_html) updateCaptcha(data.captcha_html);
            if (data.status === 'locked') {
                showLockoutBanner(data.message, data.seconds_remaining);
                loginBtn.textContent = originalText;
                if (data.show_forgot) showForgot();
                return;
            }
            loginBtn.disabled = false;
            loginBtn.textContent = originalText;
            formMsg.textContent = data.message || 'Invalid username or password.';
            formMsg.style.display = 'block';
            if (data.show_forgot) showForgot();
        })
        .catch(function () {
            loginBtn.disabled = false;
            loginBtn.textContent = originalText;
            formMsg.textContent = 'Something went wrong. Please try again.';
            formMsg.style.display = 'block';
        });
});

if (usernameInput.value.trim() !== '') { checkLockStatus(); }
</script>
</body>
</html>
//dasf
