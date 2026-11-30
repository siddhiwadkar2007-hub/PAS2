/* Login Form JavaScript */
document.addEventListener('DOMContentLoaded', function() {
  const loginForm = document.getElementById('loginForm');
  if(loginForm) {
    loginForm.addEventListener('submit', function(e) {
      const role = document.getElementById('role_key').value;
      const username = document.getElementById('username').value.trim();
      const password = document.getElementById('password').value.trim();

      if(!role || !username || !password) {
        e.preventDefault();
        alert('Please fill in all login fields.');
      }
    });
  }
});
