// Switch between the Login and Request-an-Account forms
function showForm(formId) {
    document.querySelectorAll(".form-box").forEach(f => f.classList.remove("active"));
    document.getElementById(formId).classList.add("active");
}

document.querySelectorAll("[data-show]").forEach(link => {
    link.addEventListener("click", e => {
        e.preventDefault();               // stops the page jumping to the top
        showForm(link.dataset.show);
    });
});

function setMessage(id, text, type) {
    const el = document.getElementById(id);
    el.textContent = text;
    el.className = "message " + (type || "");
}

// ---- Login (FR-001) ----
// PROTOTYPE ONLY: the real check must happen on the server against a hashed password.
document.getElementById("login").addEventListener("submit", e => {
    e.preventDefault();
    const email = document.getElementById("login-email").value.trim();
    const password = document.getElementById("login-password").value;

    if (!email || !password) {
        setMessage("login-message", "Please enter your email and password.", "error");
        return;
    }
    // TODO: fetch("/api/login", { method: "POST", ... }) then redirect to the dashboard
    setMessage("login-message", "Backend not connected yet (prototype).", "error");
});

// ---- Account request (FR-002) ----
// The user never chooses a role. An admin approves the request and assigns it.
document.getElementById("register").addEventListener("submit", e => {
    e.preventDefault();
    const name = document.getElementById("reg-name").value.trim();
    const email = document.getElementById("reg-email").value.trim();
    const committee = document.getElementById("reg-committee").value;
    const pw = document.getElementById("reg-password").value;
    const confirm = document.getElementById("reg-confirm").value;

    if (!name || !email || !committee) {
        setMessage("register-message", "Please fill in all fields.", "error");
    } else if (pw.length < 8) {
        setMessage("register-message", "Password must be at least 8 characters.", "error");
    } else if (pw !== confirm) {
        setMessage("register-message", "Passwords do not match.", "error");
    } else {
        // TODO: POST to the server; store status = "pending", role = null
        setMessage("register-message", "Request sent. Please wait for admin approval.", "success");
        e.target.reset();
    }
});
