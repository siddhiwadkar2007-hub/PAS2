/* Attendance Marking JavaScript */
document.addEventListener('DOMContentLoaded', function() {
  const toggleBtns = document.querySelectorAll('.att-toggle');
  toggleBtns.forEach(btn => {
    btn.addEventListener('click', function() {
      const current = this.getAttribute('data-status');
      const input = this.nextElementSibling;
      if(current === 'Present') {
        this.setAttribute('data-status', 'Absent');
        this.classList.remove('btn-success');
        this.classList.add('btn-danger');
        this.textContent = 'Absent';
        if(input) input.value = 'Absent';
      } else {
        this.setAttribute('data-status', 'Present');
        this.classList.remove('btn-danger');
        this.classList.add('btn-success');
        this.textContent = 'Present';
        if(input) input.value = 'Present';
      }
    });
  });
});
