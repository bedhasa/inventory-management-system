document.addEventListener('DOMContentLoaded', function() {
    // 1. Sidebar Toggle Logic (reused for consistency)
    var sidebarToggle = document.getElementById('sidebarToggle');
    var wrapper = document.getElementById('wrapper');
    if (sidebarToggle && wrapper) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            wrapper.classList.toggle('toggled');
        });
    }

    if (window.innerWidth >= 768) {
        wrapper.classList.remove('toggled');
    } else {
        wrapper.classList.add('toggled');
    }

    // 2. Dark/Light Mode Toggle
    const darkModeSwitch = document.getElementById('darkModeSwitch');
    const body = document.body;

    // Check for saved mode preference on load
    if (localStorage.getItem('theme') === 'dark') {
        body.classList.add('dark-mode');
        darkModeSwitch.checked = true;
    }

    darkModeSwitch.addEventListener('change', function() {
        if (this.checked) {
            body.classList.add('dark-mode');
            localStorage.setItem('theme', 'dark');
        } else {
            body.classList.remove('dark-mode');
            localStorage.setItem('theme', 'light');
        }
    });
    
    // 3. Theme Switcher
    const themeSwitcher = document.getElementById('theme-switcher');
    themeSwitcher.addEventListener('click', function(e) {
        if (e.target.tagName === 'BUTTON') {
            // Remove active class from all buttons
            document.querySelectorAll('#theme-switcher .btn').forEach(btn => {
                btn.classList.remove('active');
            });
            // Add active class to clicked button
            e.target.classList.add('active');

            // Change the body class to apply the new theme
            const newTheme = e.target.dataset.theme;
            body.className = ''; // Reset all body classes
            body.classList.add('theme-' + newTheme);
            if(darkModeSwitch.checked) {
                body.classList.add('dark-mode');
            }
        }
    });

    // 4. Logout Functionality
    const logoutBtns = document.querySelectorAll('#logoutBtn, #logoutBtn2');
    logoutBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            alert("You have been logged out.");
            // In a real application, you would clear local storage and redirect to the login page.
            window.location.href = 'index.html';
        });
    });
});