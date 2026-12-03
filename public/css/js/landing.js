document.addEventListener("DOMContentLoaded", () => {
    document.body.classList.add("js-ready");

    const navbar = document.querySelector(".navbar-mana");
    if (navbar) {
        window.addEventListener("scroll", () => {
            if (window.scrollY > 40) {
                navbar.classList.add("scrolled");
            } else {
                navbar.classList.remove("scrolled");
            }
        });
    }

    const reveals = document.querySelectorAll(".reveal");
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add("active");
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.05 });

    reveals.forEach((el) => observer.observe(el));

    document.querySelectorAll('a[href="#caracteristicas"]').forEach((link) => {
        link.addEventListener("click", () => {
            reveals.forEach((el) => el.classList.add("active"));
        });
    });

    if (window.location.hash === "#caracteristicas") {
        reveals.forEach((el) => el.classList.add("active"));
    }
});