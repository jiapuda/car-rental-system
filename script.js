/* ========================================
   INDIVIDUAL CAR PHOTO UPLOAD
======================================== */

document.querySelectorAll(
    '[data-photo-slot]'
).forEach(slot => {

    const input = slot.querySelector(
        '[data-slot-input]'
    );

    const preview = slot.querySelector(
        '[data-slot-preview]'
    );

    const placeholder = slot.querySelector(
        '[data-slot-placeholder]'
    );

    const button = slot.querySelector(
        '[data-slot-button]'
    );

    const filename = slot.querySelector(
        '[data-slot-filename]'
    );

    if (
        !input ||
        !preview ||
        !placeholder ||
        !button ||
        !filename
    ) return;

    const angle = slot.dataset.angle;

    const title =
        angle.charAt(0).toUpperCase() +
        angle.slice(1);

    const originalSource =
        preview.getAttribute('src') || '';

    const originalButton =
        button.textContent.trim();

    const originalFilename =
        filename.textContent.trim();

    let previewUrl = null;


    /* RESTORE ORIGINAL PHOTO */

    function restoreOriginalPhoto() {

        if (previewUrl) {

            URL.revokeObjectURL(previewUrl);

            previewUrl = null;
        }

        if (originalSource) {

            preview.src = originalSource;

            preview.hidden = false;

            placeholder.hidden = true;

        } else {

            preview.removeAttribute('src');

            preview.hidden = true;

            placeholder.hidden = false;
        }

        button.textContent = originalButton;

        filename.textContent = originalFilename;

        slot.classList.remove('photo-selected');
    }


    /* PHOTO CHANGE EVENT */

    input.addEventListener('change', () => {

        const file = input.files[0];

        if (!file) {

            restoreOriginalPhoto();

            return;
        }

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        /* VALIDATE FILE TYPE */

        if (!allowedTypes.includes(file.type)) {

            alert(
                'Please select a JPG, PNG or WebP image.'
            );

            input.value = '';

            restoreOriginalPhoto();

            return;
        }

        /* VALIDATE FILE SIZE */

        if (file.size > 5000000) {

            alert(
                'The photo must not exceed 5 MB.'
            );

            input.value = '';

            restoreOriginalPhoto();

            return;
        }

        /* CREATE PHOTO PREVIEW */

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(file);

        preview.src = previewUrl;

        preview.hidden = false;

        placeholder.hidden = true;

        button.textContent =
            'Replace ' + title + ' Photo';

        filename.textContent = file.name;

        slot.classList.add('photo-selected');

        /* CUSTOM PHOTO EVENT */

        slot.dispatchEvent(

            new CustomEvent(
                'car:photo-selected',
                {
                    bubbles: true,

                    detail: {
                        angle: angle,
                        filename: file.name,
                        size: file.size
                    }
                }
            )
        );
    });


    /* FORM RESET EVENT */

    input.form?.addEventListener('reset', () => {

        restoreOriginalPhoto();
    });
});


/* ========================================
   CAR PHOTO CAROUSEL
======================================== */

function movePhoto(carousel, step) {

    if (!carousel) return;

    const images = [
        ...carousel.querySelectorAll(
            '.carousel-image'
        )
    ];

    if (images.length < 2) return;

    const current = images.findIndex(
        image => !image.hidden
    );

    const next = (
        Math.max(0, current) +
        step +
        images.length
    ) % images.length;

    images.forEach((image, index) => {

        image.hidden = index !== next;
    });

    /* UPDATE COUNTER */

    const counter = carousel.querySelector(
        '.carousel-count'
    );

    if (counter) {

        counter.textContent =
            `${next + 1} / ${images.length}`;
    }

    /* UPDATE ANGLE LABEL */

    const angleLabel = carousel.querySelector(
        '[data-carousel-angle]'
    );

    if (angleLabel) {

        angleLabel.textContent =
            images[next].dataset.photoAngle || '';
    }

    /* CUSTOM CAROUSEL EVENT */

    carousel.dispatchEvent(

        new CustomEvent(
            'car:photo-changed',
            {
                bubbles: true,

                detail: {
                    index: next,
                    angle: images[next].dataset.photoAngle
                }
            }
        )
    );
}


/* ========================================
   CAROUSEL CLICK EVENTS
======================================== */

document.addEventListener('click', event => {

    const arrow = event.target.closest(
        '[data-step]'
    );

    if (arrow) {

        movePhoto(
            arrow.closest('[data-carousel]'),
            Number(arrow.dataset.step)
        );
    }

    if (event.target.closest('[data-print]')) {

        window.print();
    }
});


/* ========================================
   CAROUSEL KEYBOARD EVENTS
======================================== */

document.addEventListener('keydown', event => {

    const carousel = event.target.closest(
        '[data-carousel]'
    );

    if (
        !carousel ||
        ![
            'ArrowLeft',
            'ArrowRight'
        ].includes(event.key)
    ) return;

    event.preventDefault();

    movePhoto(
        carousel,
        event.key === 'ArrowLeft' ? -1 : 1
    );
});


/* ========================================
   VIEW CAR DETAILS
======================================== */

document.addEventListener('click', event => {

    const open = event.target.closest(
        '[data-view-car]'
    );

    if (open) {

        const dialog = document.getElementById(
            open.dataset.viewCar
        );

        if (dialog && !dialog.open) {

            dialog.showModal();
        }
    }

    const close = event.target.closest(
        '[data-close-car]'
    );

    if (close) {

        close.closest('dialog')?.close();
    }
});


/* ========================================
   PAYMENT CURRENCY FORMAT
======================================== */

function formatPayment(amount) {

    return new Intl.NumberFormat('en-PH', {

        style: 'currency',

        currency: 'PHP',

        minimumFractionDigits: 2

    }).format(amount);
}


/* ========================================
   GET PAYMENT DETAILS
======================================== */

function getPaymentDetails(checkout) {

    const type = checkout.querySelector(
        'input[name="payment_type"]:checked'
    )?.value;

    const method = checkout.querySelector(
        'input[name="method"]:checked'
    )?.value;

    const balance = Number(
        checkout.dataset.balance
    );

    const down = Number(
        checkout.dataset.down
    );

    const amount = type === 'down'
        ? down
        : balance;

    return {

        type,

        method,

        amount,

        remaining: Math.max(
            0,
            Math.round(
                (balance - amount) * 100
            ) / 100
        )
    };
}


/* ========================================
   PAYMENT SELECTION EVENT
======================================== */

function updatePaymentSelection(checkout) {

    const details = getPaymentDetails(checkout);

    const amount = checkout.querySelector(
        '[data-payment-amount]'
    );

    const reviewButton = checkout.querySelector(
        '[data-review-payment]'
    );

    const confirmed = checkout.querySelector(
        '[data-payment-confirmed]'
    );

    if (amount) {

        amount.textContent =
            formatPayment(details.amount);
    }

    if (reviewButton) {

        reviewButton.disabled =
            !details.method || !details.type;
    }

    if (confirmed) {
        confirmed.value = '0';
    }

    checkout.querySelectorAll(
        '.payment-choice'
    ).forEach(choice => {

        const radio = choice.querySelector(
            'input[type="radio"]'
        );

        choice.classList.toggle(
            'selected',
            Boolean(radio?.checked)
        );
    });

    checkout.dispatchEvent(

        new CustomEvent(
            'payment:selection-changed',
            {
                bubbles: true,
                detail: details
            }
        )
    );
}


document.querySelectorAll(
    '[data-payment-checkout]'
).forEach(checkout => {

    updatePaymentSelection(checkout);
});


document.addEventListener('change', event => {

    const checkout = event.target.closest(
        '[data-payment-checkout]'
    );

    if (!checkout) return;

    if (
        event.target.name === 'payment_type' ||
        event.target.name === 'method'
    ) {

        updatePaymentSelection(checkout);
    }
});


/* ========================================
   REVIEW PAYMENT EVENT
======================================== */

document.addEventListener('click', event => {

    const reviewButton = event.target.closest(
        '[data-review-payment]'
    );

    if (!reviewButton) return;

    const checkout = reviewButton.closest(
        '[data-payment-checkout]'
    );

    if (!checkout) return;

    const details = getPaymentDetails(checkout);

    if (!details.method || !details.type) {

        alert(
            'Please select a payment type and method.'
        );

        return;
    }

    let typeLabel;

    if (details.type === 'down') {

        typeLabel = 'Down Payment (50%)';

    } else if (
        Number(checkout.dataset.balance) <
        Number(checkout.dataset.total)
    ) {

        typeLabel = 'Remaining Balance';

    } else {

        typeLabel = 'Full Payment (100%)';
    }

    checkout.querySelector(
        '[data-review-type]'
    ).textContent = typeLabel;

    checkout.querySelector(
        '[data-review-method]'
    ).textContent = details.method;

    checkout.querySelector(
        '[data-review-amount]'
    ).textContent = formatPayment(details.amount);

    checkout.querySelector(
        '[data-review-balance]'
    ).textContent = formatPayment(details.remaining);

    checkout.querySelector(
        '[data-reviewed-amount]'
    ).value = details.amount.toFixed(2);

    checkout.querySelector(
        '[data-payment-selection]'
    ).hidden = true;

    checkout.querySelector(
        '[data-payment-review]'
    ).hidden = false;

    checkout.querySelector(
        '[data-payment-confirmed]'
    ).value = '1';

    checkout.dispatchEvent(

        new CustomEvent(
            'payment:review-opened',
            {
                bubbles: true,
                detail: details
            }
        )
    );
});


/* ========================================
   RETURN TO PAYMENT SELECTION
======================================== */

document.addEventListener('click', event => {

    const back = event.target.closest(
        '[data-back-payment]'
    );

    if (!back) return;

    const checkout = back.closest(
        '[data-payment-checkout]'
    );

    if (!checkout) return;

    checkout.querySelector(
        '[data-payment-selection]'
    ).hidden = false;

    checkout.querySelector(
        '[data-payment-review]'
    ).hidden = true;

    checkout.querySelector(
        '[data-payment-confirmed]'
    ).value = '0';
});


/* ========================================
   CASHIER REJECTION EVENTS
======================================== */

document.addEventListener('click', event => {

    const show = event.target.closest(
        '[data-show-rejection]'
    );

    if (show) {

        const panel = show.closest(
            '.demo-payment'
        );

        const rejection = panel?.querySelector(
            '[data-rejection-panel]'
        );

        if (rejection) {

            rejection.hidden = false;

            rejection.querySelector(
                'input[name="reason"]'
            )?.focus();
        }
    }

    const hide = event.target.closest(
        '[data-hide-rejection]'
    );

    if (hide) {

        const rejection = hide.closest(
            '[data-rejection-panel]'
        );

        if (rejection) {

            rejection.hidden = true;
        }
    }
});


/* ========================================
   FORM SUBMISSION EVENTS
======================================== */

document.addEventListener('submit', event => {

    const form = event.target;

    const checkout = form.closest(
        '[data-payment-checkout]'
    );

    /* PAYMENT VALIDATION */

    if (checkout) {

        const confirmed = checkout.querySelector(
            '[data-payment-confirmed]'
        ).value;

        const review = checkout.querySelector(
            '[data-payment-review]'
        );

        if (
            confirmed !== '1' ||
            review.hidden
        ) {

            event.preventDefault();

            alert(
                'Please review your payment before confirming.'
            );

            return;
        }
    }

    /* PREVENT DUPLICATE SUBMISSION */

    if (form.dataset.submitting === 'true') {

        event.preventDefault();

        return;
    }

    form.dataset.submitting = 'true';

    form.setAttribute(
        'aria-busy',
        'true'
    );

    /* PAYMENT CONFIRMATION EVENT */

    if (checkout) {

        checkout.dispatchEvent(

            new CustomEvent(
                'payment:confirmed',
                {
                    bubbles: true,
                    detail: getPaymentDetails(checkout)
                }
            )
        );
    }

    /* CAR SAVE EVENT */

    if (
        form.classList.contains('car-editor-form')
    ) {

        form.dispatchEvent(

            new CustomEvent(
                'car:save-requested',
                {
                    bubbles: true
                }
            )
        );
    }
});


/* ========================================
   RESET FORM SUBMISSION STATE
======================================== */

window.addEventListener('pageshow', () => {

    document.querySelectorAll(
        'form[data-submitting]'
    ).forEach(form => {

        delete form.dataset.submitting;

        form.removeAttribute('aria-busy');
    });
});

(() => {

    'use strict';

    const loadingStates = new Map();

    /* ========================================
       ACTION-SPECIFIC LOADING MESSAGES
    ======================================== */

    const loadingMessages = {

        login: 'Signing in...',

        register: 'Creating account...',

        verify: 'Verifying email...',

        logout: 'Signing out...',

        setup: 'Setting up account...',

        create_user: 'Creating account...',

        save_car: 'Saving vehicle...',

        toggle_car: 'Updating vehicle...',

        toggle_user: 'Updating account...',

        book: 'Submitting reservation...',

        simulate_payment: 'Submitting payment...',

        approve_payment: 'Approving payment...',

        reject_payment: 'Rejecting payment...',

        pay: 'Processing payment...',

        pickup: 'Confirming pickup...',

        return: 'Confirming return...',

        complete: 'Completing rental...',

        cancel: 'Cancelling reservation...'

    };


    /* ========================================
       GET FORM ACTION
    ======================================== */

    function getFormAction(form) {

        const action = form.querySelector(
            'input[name="action"]'
        );

        return action?.value || '';

    }


    /* ========================================
       SHOW LOADING FEEDBACK
    ======================================== */

    function showLoading(form, button, message) {

        if (loadingStates.has(form)) {

            return;

        }

        const status = document.createElement('span');

        status.className = 'form-loading-message';

        status.setAttribute('role', 'status');

        status.setAttribute('aria-live', 'polite');

        status.textContent = message;


        const originalAriaDisabled = button
            ? button.getAttribute('aria-disabled')
            : null;


        loadingStates.set(form, {

            button,

            status,

            originalAriaDisabled

        });


        form.classList.add('ui-form-processing');


        if (button) {

            button.classList.add(
                'ui-button-processing'
            );

            button.setAttribute(
                'aria-disabled',
                'true'
            );

            button.insertAdjacentElement(
                'afterend',
                status
            );

        } else {

            form.append(status);

        }


        /* CUSTOM LOADING EVENT */

        form.dispatchEvent(

            new CustomEvent(

                'ui:loading-started',

                {

                    bubbles: true,

                    detail: {

                        action: getFormAction(form),

                        message: message

                    }

                }

            )

        );

    }


    /* ========================================
       RESTORE LOADING FEEDBACK
    ======================================== */

    function restoreLoading(form) {

        const state = loadingStates.get(form);

        if (!state) {

            return;

        }

        const {

            button,

            status,

            originalAriaDisabled

        } = state;


        form.classList.remove(
            'ui-form-processing'
        );


        if (button) {

            button.classList.remove(
                'ui-button-processing'
            );

            if (originalAriaDisabled === null) {

                button.removeAttribute(
                    'aria-disabled'
                );

            } else {

                button.setAttribute(

                    'aria-disabled',

                    originalAriaDisabled

                );

            }

        }


        status.remove();

        loadingStates.delete(form);


        /* CUSTOM LOADING COMPLETION EVENT */

        form.dispatchEvent(

            new CustomEvent(

                'ui:loading-reset',

                {

                    bubbles: true,

                    detail: {

                        action: getFormAction(form)

                    }

                }

            )

        );

    }


    /* ========================================
       FORM SUBMISSION FEEDBACK
    ======================================== */

    document.addEventListener(

        'submit',

        event => {

            const form = event.target;

            if (!(form instanceof HTMLFormElement)) {

                return;

            }


            /* KEEP EXISTING VALIDATION */

            if (event.defaultPrevented) {

                return;

            }


            /* ONLY HANDLE RECOGNIZED POST ACTIONS */

            if (form.method.toLowerCase() !== 'post') {

                return;

            }

            const action = getFormAction(form);

            if (!Object.prototype.hasOwnProperty.call(
                loadingMessages,
                action
            )) {

                return;

            }


            const button = event.submitter ||

                form.querySelector(

                    'button[type="submit"], ' +
                    'button:not([type]), ' +
                    'input[type="submit"]'

                );


            /* WAIT FOR EXISTING SUBMIT HANDLERS */

            queueMicrotask(() => {

                if (event.defaultPrevented) {

                    return;

                }


                /* RESPECT EXISTING SUBMISSION STATE */

                if (form.dataset.submitting !== 'true') {

                    return;

                }

                showLoading(

                    form,

                    button,

                    loadingMessages[action]

                );

            });

        }

    );


    /* ========================================
       RESTORE AFTER BROWSER BACK NAVIGATION
    ======================================== */

    window.addEventListener('pageshow', () => {

        [...loadingStates.keys()].forEach(form => {

            restoreLoading(form);

        });

    });


    /* ========================================
       ACCESSIBLE CAROUSEL FEEDBACK
    ======================================== */

    document.querySelectorAll(

        '[data-carousel]'

    ).forEach(carousel => {

        const counter = carousel.querySelector(

            '.carousel-count'

        );

        if (counter) {

            counter.setAttribute(

                'aria-live',

                'polite'

            );

            counter.setAttribute(

                'aria-atomic',

                'true'

            );

        }

    });


    /* ========================================
       ACCESSIBLE AVAILABILITY FEEDBACK
    ======================================== */

    document.querySelectorAll(

        '[data-availability-message]'

    ).forEach(message => {

        message.setAttribute(

            'role',

            'status'

        );

        message.setAttribute(

            'aria-live',

            'polite'

        );

        message.setAttribute(

            'aria-atomic',

            'true'

        );

    });


    /* ========================================
       ACCESSIBLE ACTIVE NAVIGATION
    ======================================== */

    document.querySelectorAll(

        'nav a.selected'

    ).forEach(link => {

        link.setAttribute(

            'aria-current',

            'page'

        );

    });

})();
