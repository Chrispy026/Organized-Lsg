// script.js – JavaScript runs INSIDE THE BROWSER (PHP runs on the server, before the page arrives).
// Here we only do small convenience things. The real security checks are in PHP.

// ---------------------------------------------------------------
// 1. Switch between the Login form and the Request-an-Account form
// ---------------------------------------------------------------
// "document" is the whole web page. The page is a tree of elements (the DOM), and
// JavaScript can find elements and change them.
function showForm(formId) {
    // querySelectorAll finds EVERY element matching the CSS selector ".form-box".
    // forEach runs the code for each one: here, hide it by removing the "active" class.
    document.querySelectorAll(".form-box").forEach(function (form) {
        form.classList.remove("active");
    });
    // getElementById finds the ONE element with that id; add "active" so CSS shows it.
    document.getElementById(formId).classList.add("active");
}

// Find every link that has a data-show="..." attribute (see index.php).
document.querySelectorAll("[data-show]").forEach(function (link) {
    // addEventListener = "when this happens, run this function".
    link.addEventListener("click", function (event) {
        event.preventDefault();          // don't follow the "#" link (it would jump to the page top)
        showForm(link.dataset.show);     // link.dataset.show is the value of data-show="..."
    });
});

// ---------------------------------------------------------------
// 2. Check "confirm password" before sending the form
// ---------------------------------------------------------------
// This just saves the user a round trip to the server. register.php checks it again,
// because a user (or attacker) can switch JavaScript off.
const registerForm = document.getElementById("register");   // "const" = a variable that won't be reassigned

if (registerForm) {   // only run if this page actually has the register form
    registerForm.addEventListener("submit", function (event) {
        const password = document.getElementById("reg-password").value;
        const confirm  = document.getElementById("reg-confirm").value;
        const message  = document.getElementById("register-message");

        if (password !== confirm) {                 // !== means "is not equal to"
            event.preventDefault();                 // cancel the submit: nothing is sent to PHP
            message.textContent = "Passwords do not match.";
            message.className = "message error";
        }
    });
}
