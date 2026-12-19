/**
 * DIS - Data Integrated Solutions
 * Lightweight, Static & Accessible Frontend Script
 * (No artificial counter tickers or dynamic simulation gimmicks)
 */

document.addEventListener('DOMContentLoaded', () => {
    // =========================================================================
    // 1. Sticky Navigation Header Elevation on Scroll
    // =========================================================================
    const siteHeader = document.getElementById('siteHeader');
    
    const handleScroll = () => {
        if (window.scrollY > 30) {
            siteHeader?.classList.add('scrolled');
        } else {
            siteHeader?.classList.remove('scrolled');
        }
    };
    
    window.addEventListener('scroll', handleScroll, { passive: true });
    handleScroll();

    // =========================================================================
    // 2. Mobile Drawer Navigation Toggle & Accessibility
    // =========================================================================
    const hamburgerBtn = document.getElementById('hamburgerBtn');
    const mobileDrawer = document.getElementById('mobileDrawer');
    const drawerOverlay = document.getElementById('drawerOverlay');
    const drawerCloseBtn = document.getElementById('drawerCloseBtn');

    const openDrawer = () => {
        mobileDrawer?.classList.add('open');
        hamburgerBtn?.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    };

    const closeDrawer = () => {
        mobileDrawer?.classList.remove('open');
        hamburgerBtn?.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    };

    hamburgerBtn?.addEventListener('click', openDrawer);
    drawerCloseBtn?.addEventListener('click', closeDrawer);
    drawerOverlay?.addEventListener('click', closeDrawer);

    // Close on Escape key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && mobileDrawer?.classList.contains('open')) {
            closeDrawer();
        }
    });

    // Close drawer when any navigation link is clicked
    const drawerLinks = document.querySelectorAll('.drawer-link');
    drawerLinks.forEach(link => {
        link.addEventListener('click', () => {
            closeDrawer();
        });
    });
});
