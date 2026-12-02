/* 登录页 */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('loginForm');
    const errBox = document.getElementById('loginError');
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      errBox.hidden = true;
      const fd = new FormData(form);
      try {
        await App.api('login', {
          username: fd.get('username'),
          password: fd.get('password'),
        });
        location.href = '?r=books';
      } catch (e) {
        errBox.textContent = e.message;
        errBox.hidden = false;
      }
    });
  });
})();
