const showRegister = document.getElementById("showRegister");
const showLogin = document.getElementById("showLogin");

const loginForm = document.getElementById("loginForm");
const registerForm = document.getElementById("registerForm");

if (showRegister) {
    showRegister.addEventListener("click", function(e) {
        e.preventDefault();

        loginForm.classList.add("hidden");
        registerForm.classList.remove("hidden");
    });
}


if (showLogin) {
    showLogin.addEventListener("click", function(e) {
        e.preventDefault();

        registerForm.classList.add("hidden");
        loginForm.classList.remove("hidden");
    });
}


function togglePassword(inputId, button) {

    const input = document.getElementById(inputId);

    if (input.type === "password") {
        input.type = "text";
        button.textContent = "Hide";
    } else {
        input.type = "password";
        button.textContent = "Show";
    }
}


const register = document.getElementById("register");

if (register) {
    register.addEventListener("submit", function(e) {

        const password = document.getElementById("registerPassword").value;
        const confirmPassword = document.getElementById("confirmPassword").value;

        if (password !== confirmPassword) {
            e.preventDefault();
            alert("Passwords do not match!");
        }

    });
}


const forgotPassword = document.getElementById("forgotPassword");

if (forgotPassword) {
    forgotPassword.addEventListener("click", function(e) {
        e.preventDefault();

        alert("Please contact your system administrator to reset your password.");
    });
}


const messageBox = document.getElementById("messageBox");

if (messageBox && messageBox.textContent.trim() !== "") {

    messageBox.style.display = "block";

    setTimeout(function() {
        messageBox.style.display = "none";
    }, 4000);
}


const urlParams = new URLSearchParams(window.location.search);
