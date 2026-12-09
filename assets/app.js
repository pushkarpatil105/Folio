const menu = document.querySelector("#menu");
menu.addEventListener("click", () => {
  const open = document.querySelector("#navigation").classList.toggle("open");
  menu.setAttribute("aria-expanded", String(open));
});
const confirmation = document.querySelector('[name="confirmation"]');
if (confirmation) {
  const password = confirmation.form.elements.password;
  const validate = () =>
    confirmation.setCustomValidity(
      confirmation.value === password.value
        ? ""
        : "Enter the same password in both fields.",
    );
  password.addEventListener("input", validate);
  confirmation.addEventListener("input", validate);
}
