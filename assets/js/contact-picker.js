/**
 * Web Contact Picker API Helper & Mobile Number Sanitizer
 * 
 * Direct Native Phone Contacts Trigger: Invokes native Android System Phonebook directly.
 * No file manager, no fallback modals.
 */

(function () {
    'use strict';

    // 1. Phone Number Sanitizer
    function sanitizePhoneNumberJS(rawTel) {
        if (!rawTel) return '';
        let cleaned = String(rawTel).trim().replace(/[^\d+]/g, '');
        if (cleaned.startsWith('00')) {
            cleaned = '+' + cleaned.slice(2);
        }
        return cleaned;
    }

    // 2. Direct Contact Selection Handler
    async function handleContactPick(targetInput) {
        if (!targetInput) return;
        targetInput.focus();

        // Check if on unsecure HTTP (non-localhost IP on mobile) -> Redirect to HTTPS so Chrome enables Phone Contacts
        if (location.protocol === 'http:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            if (confirm('🔒 Android Chrome requires HTTPS to open your Phone Contacts app directly.\n\nWould you like to switch to HTTPS now?')) {
                location.href = 'https://' + location.host + location.pathname + location.search;
                return;
            }
        }

        // Invoke Native Android Phonebook App
        if ('contacts' in navigator && typeof navigator.contacts.select === 'function') {
            const props = ['tel', 'name'];
            const options = { multiple: false };

            try {
                // This call opens Android Native Google Contacts App
                const contacts = await navigator.contacts.select(props, options);
                if (contacts && contacts.length > 0) {
                    const selectedContact = contacts[0];
                    if (selectedContact.tel && selectedContact.tel.length > 0) {
                        const rawNumber = selectedContact.tel[0];
                        const cleanNumber = sanitizePhoneNumberJS(rawNumber);

                        targetInput.value = cleanNumber;
                        targetInput.dispatchEvent(new Event('input', { bubbles: true }));
                        targetInput.dispatchEvent(new Event('change', { bubbles: true }));
                    } else {
                        alert('The selected contact does not have a saved phone number.');
                    }
                }
            } catch (err) {
                if (err.name !== 'AbortError') {
                    console.warn('Phone Contacts error:', err);
                }
            }
        } else {
            // On desktop browsers where Phone Contacts API is unavailable
            alert('📱 Phone Contacts picker opens natively on mobile devices (Android Chrome/Edge over HTTPS).\n\nPlease enter the mobile number manually on desktop.');
        }
    }

    // 3. Initialize Buttons on DOM load and dynamic modals
    function initContactPickers() {
        const pickerInputs = document.querySelectorAll('[data-contact-picker="true"]');

        pickerInputs.forEach(input => {
            let container = input.parentElement;
            let pickBtn = container ? container.querySelector('.btn-contact-picker') : null;

            if (!container.classList.contains('input-group')) {
                const group = document.createElement('div');
                group.className = 'input-group mb-2';
                input.parentNode.insertBefore(group, input);
                group.appendChild(input);
                input.classList.remove('mb-2');
                container = group;
            }

            if (!pickBtn) {
                pickBtn = document.createElement('button');
                pickBtn.type = 'button';
                pickBtn.className = 'btn btn-primary btn-contact-picker';
                pickBtn.innerHTML = '<i class="ri-contacts-book-2-line me-1"></i> Contacts';
                pickBtn.title = 'Select from Phone Contacts';
                container.appendChild(pickBtn);
            }

            pickBtn.style.display = 'inline-flex';
            pickBtn.style.alignItems = 'center';

            const freshBtn = pickBtn.cloneNode(true);
            pickBtn.replaceWith(freshBtn);

            freshBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                handleContactPick(input);
            });
        });
    }

    // Export globally & bind
    window.sanitizePhoneNumberJS = sanitizePhoneNumberJS;
    window.initContactPickers = initContactPickers;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initContactPickers);
    } else {
        initContactPickers();
    }

    document.addEventListener('shown.bs.modal', function () {
        initContactPickers();
    });
})();
