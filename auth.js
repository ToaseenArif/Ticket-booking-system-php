/* Tab switching between the Sign in and Sign up forms. */
const authTabs = document.querySelectorAll("#auth-tabs .tab");
const signinForm = document.getElementById("signin-form");
const signupForm = document.getElementById("signup-form");

if (authTabs && signinForm && signupForm) {
  authTabs.forEach(tab => {
    tab.addEventListener("click", () => {
      authTabs.forEach(t => t.classList.remove("active"));
      tab.classList.add("active");

      const formToShow = tab.getAttribute("data-form");
      signinForm.classList.toggle("hidden", formToShow !== "signin-form");
      signupForm.classList.toggle("hidden", formToShow !== "signup-form");
    });
  });
}

/* Password visibility toggle (Show / Hide Password Eye Icon) */
document.addEventListener("DOMContentLoaded", () => {
  const eyeIconOpen = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>`;
  const eyeIconClosed = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>`;

  document.querySelectorAll(".password-toggle-btn").forEach(btn => {
    btn.addEventListener("click", function (e) {
      e.preventDefault();
      const wrap = this.closest(".password-input-wrap");
      if (!wrap) return;
      const input = wrap.querySelector("input");
      if (!input) return;

      if (input.type === "password") {
        input.type = "text";
        this.innerHTML = eyeIconClosed;
        this.setAttribute("aria-label", "Hide password");
        this.title = "Hide password";
      } else {
        input.type = "password";
        this.innerHTML = eyeIconOpen;
        this.setAttribute("aria-label", "Show password");
        this.title = "Show password";
      }
    });
  });
});
