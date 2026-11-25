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

// ---------------------------------------------------------------
// 3. "Copy reference number" button (request_status.php)
// ---------------------------------------------------------------
// Every button that has a data-copy-target="some-id" attribute copies the text of the
// element with that id. A "callback" is a function we hand over to be called later.

// Plan B for old browsers, or pages not opened over HTTPS (the modern clipboard feature only
// works on https:// or localhost): put the text in a hidden box, select it, and ask the
// browser to copy the selection. "done" is the function to call with true/false afterwards.
function fallbackCopy(text, done) {
    const box = document.createElement("textarea");   // create a new <textarea> element in memory
    box.value = text;
    box.setAttribute("readonly", "");
    box.style.position = "fixed";                     // keep it out of the way
    box.style.opacity = "0";
    document.body.appendChild(box);                   // put it on the page...
    box.select();                                     // ...highlight its text...
    let ok = false;
    try {
        ok = document.execCommand("copy");            // ...and copy the highlighted text
    } catch (error) {
        ok = false;
    }
    document.body.removeChild(box);                   // clean up
    done(ok);
}

document.querySelectorAll("[data-copy-target]").forEach(function (button) {
    button.addEventListener("click", function () {
        const text = document.getElementById(button.dataset.copyTarget).textContent.trim();
        const feedback = document.getElementById("copy-feedback");

        // Show a message under the button (screen readers announce it too, see aria-live in the HTML).
        function done(ok) {
            feedback.textContent = ok ? "Copied!" : "Could not copy. Press and hold the number to copy it.";
        }

        // navigator.clipboard is the modern way. It returns a "promise": an object that says
        // later whether the job worked. .then(onSuccess, onFailure) runs one of the two functions.
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(
                function () { done(true); },
                function () { fallbackCopy(text, done); }
            );
        } else {
            fallbackCopy(text, done);
        }
    });
});

// ---------------------------------------------------------------
// 4. Phone menu: the sidebar slides in when you press "Menu"
// ---------------------------------------------------------------
const menuButton = document.querySelector(".menu-toggle");
const sidebar = document.getElementById("sidebar");
if (menuButton && sidebar) {
    menuButton.addEventListener("click", function () {
        const open = sidebar.classList.toggle("open");           // add/remove the "open" class
        menuButton.setAttribute("aria-expanded", open ? "true" : "false");
    });
    // Pressing Escape closes it again.
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            sidebar.classList.remove("open");
            menuButton.setAttribute("aria-expanded", "false");
        }
    });
}

// ---------------------------------------------------------------
// 5. "Print / Save as PDF" button on reports
// ---------------------------------------------------------------
document.querySelectorAll("[data-print]").forEach(function (button) {
    button.addEventListener("click", function () { window.print(); });
});
