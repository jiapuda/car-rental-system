/* ========================================
   CAR RENTAL SYSTEM
   RESERVATION EVENT-DRIVEN PROGRAMMING
======================================== */

(() => {

    'use strict';

    const states = new WeakMap();

    const currency = new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP'
    });

    /* ========================================
       CUSTOM EVENT DISPATCHER
    ======================================== */

    function emit(element, name, detail = {}) {

        element.dispatchEvent(
            new CustomEvent(name, {
                bubbles: true,
                detail
            })
        );
    }

    /* ========================================
       FORMATTING HELPERS
    ======================================== */

    function formatMoney(value) {

        return currency.format(Number(value) || 0);
    }

    function nextDate(value) {

        const date = new Date(value + 'T00:00:00Z');

        date.setUTCDate(date.getUTCDate() + 1);

        return date.toISOString().slice(0, 10);
    }

    function formatDate(value) {

        return new Date(value + 'T00:00:00Z')
            .toLocaleDateString('en-PH', {
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                timeZone: 'UTC'
            });
    }

    function setText(element, selector, value) {

        const target = element.querySelector(selector);

        if (target) {
            target.textContent = value;
        }
    }

    /* ========================================
       AVAILABILITY MESSAGE
    ======================================== */

    function setMessage(dialog, message, type = '') {

        const element = dialog.querySelector(
            '[data-availability-message]'
        );

        element.textContent = message;

        element.className =
            'booking-availability' +
            (type ? ' ' + type : '');
    }

    /* ========================================
       GET RENTAL DATES
    ======================================== */

    function getDates(dialog) {

        return {

            start: dialog.querySelector(
                'input[name="start"]'
            ).value,

            end: dialog.querySelector(
                'input[name="end"]'
            ).value

        };
    }

    /* ========================================
       RESERVATION STATE
    ======================================== */

    function getState(dialog) {

        if (!states.has(dialog)) {

            states.set(dialog, {

                available: false,

                summary: null,

                controller: null,

                requestId: 0,

                timer: null,

                checkedDates: null

            });
        }

        return states.get(dialog);
    }

    /* ========================================
       GET PAYMENT DETAILS
    ======================================== */

    function paymentDetails(dialog, summary) {

        const type = dialog.querySelector(
            'input[name="payment_type"]:checked'
        )?.value;

        const method = dialog.querySelector(
            'input[name="method"]:checked'
        )?.value;

        const amount = type === 'full'
            ? Number(summary.total)
            : Number(summary.down);

        return {

            type,

            method,

            amount,

            remaining: Math.max(
                0,
                Math.round(
                    (Number(summary.total) - amount) * 100
                ) / 100
            )

        };
    }

    /* ========================================
       UPDATE PAYMENT SELECTION
    ======================================== */

    function updateInitialPayment(dialog, summary) {

        const payment = paymentDetails(
            dialog,
            summary
        );

        setText(
            dialog,
            '[data-choice-down]',
            formatMoney(summary.down)
        );

        setText(
            dialog,
            '[data-choice-full]',
            formatMoney(summary.total)
        );

        setText(
            dialog,
            '[data-initial-payment]',
            formatMoney(payment.amount)
        );

        setText(
            dialog,
            '[data-rental-balance]',
            formatMoney(payment.remaining)
        );

        emit(
            dialog,
            'booking:payment-selection-changed',
            payment
        );
    }

    /* ========================================
       RESET RESERVATION REVIEW
    ======================================== */

    function resetReview(dialog) {

        dialog.querySelector(
            'input[name="reviewed_amount"]'
        ).value = '';

        dialog.querySelector(
            '[data-booking-selection]'
        ).hidden = false;

        dialog.querySelector(
            '[data-booking-review]'
        ).hidden = true;

        dialog.querySelector(
            'input[name="booking_reviewed"]'
        ).value = '0';

        dialog.querySelector(
            'input[name="reviewed_total"]'
        ).value = '';

        dialog.querySelector(
            '[data-review-booking]'
        ).disabled = true;
    }

    /* ========================================
       UPDATE RENTAL SUMMARY
    ======================================== */

    function updateSummary(dialog, summary) {

        setText(
            dialog,
            '[data-rental-rate]',
            formatMoney(summary.rate)
        );

        setText(
            dialog,
            '[data-rental-days]',
            `${summary.days} day${summary.days === 1 ? '' : 's'}`
        );

        setText(
            dialog,
            '[data-rental-total]',
            formatMoney(summary.total)
        );

        setText(
            dialog,
            '[data-rental-down]',
            formatMoney(summary.down)
        );

        setText(
            dialog,
            '[data-rental-balance]',
            formatMoney(summary.balance)
        );

        updateInitialPayment(
            dialog,
            summary
        );

        emit(
            dialog,
            'booking:cost-calculated',
            summary
        );
    }

    /* ========================================
       DATE VALIDATION
    ======================================== */

    function validateDates(dialog) {

        const { start, end } = getDates(dialog);

        if (!start || !end) {

            return {

                valid: false,

                message: 'Select pickup and return dates.'

            };
        }

        if (start < dialog.dataset.today) {

            return {

                valid: false,

                message: 'Pickup date cannot be in the past.'

            };
        }

        if (end <= start) {

            return {

                valid: false,

                message: 'Return date must be after pickup.'

            };
        }

        const days = Math.round(

            (
                Date.parse(end + 'T00:00:00Z') -
                Date.parse(start + 'T00:00:00Z')
            ) / 86400000

        );

        return {

            valid: days > 0,

            days,

            start,

            end

        };
    }

    /* ========================================
       ASYNCHRONOUS AVAILABILITY CHECK
    ======================================== */

    async function checkAvailability(dialog, dates) {

        const state = getState(dialog);

        const requestId = ++state.requestId;

        state.controller?.abort();

        state.controller = new AbortController();

        setMessage(
            dialog,
            'Checking vehicle availability...',
            'checking'
        );

        const params = new URLSearchParams({

            car_id: dialog.dataset.carId,

            start: dates.start,

            end: dates.end

        });

        try {

            const response = await fetch(

                'booking_availability.php?' +
                params.toString(),

                {

                    signal: state.controller.signal,

                    cache: 'no-store',

                    credentials: 'same-origin'

                }
            );

            const data = await response.json();

            if (
                requestId !== state.requestId ||
                !dialog.open
            ) {
                return;
            }

            if (!response.ok || !data.success) {

                throw new Error(

                    data.message ||
                    'Unable to check availability.'

                );
            }

            state.available = data.available === true;

            state.summary = data.summary || null;

            state.checkedDates = {

                start: dates.start,

                end: dates.end

            };

            if (data.summary) {

                updateSummary(
                    dialog,
                    data.summary
                );
            }

            setMessage(

                dialog,

                data.message,

                state.available
                    ? 'available'
                    : 'unavailable'

            );

            dialog.querySelector(
                '[data-review-booking]'
            ).disabled =

                !state.available ||
                !state.summary;

            emit(
                dialog,
                'booking:availability-checked',
                data
            );

        } catch (error) {

            if (
                error.name === 'AbortError' ||
                requestId !== state.requestId
            ) {
                return;
            }

            state.available = false;

            state.summary = null;

            setMessage(

                dialog,

                error.message ||
                'Availability check failed. Please try again.',

                'unavailable'

            );
        }
    }

    /* ========================================
       RENTAL DATE CHANGE EVENT
    ======================================== */

    function handleDateChange(dialog) {

        const state = getState(dialog);

        clearTimeout(state.timer);

        state.controller?.abort();

        state.requestId++;

        state.available = false;

        state.summary = null;

        state.checkedDates = null;

        resetReview(dialog);

        const pickup = dialog.querySelector(
            'input[name="start"]'
        );

        const returned = dialog.querySelector(
            'input[name="end"]'
        );

        returned.min = nextDate(
            pickup.value || dialog.dataset.today
        );

        if (
            pickup.value &&
            returned.value &&
            returned.value <= pickup.value
        ) {
            returned.value = '';
        }

        const dates = validateDates(dialog);

        emit(

            dialog,

            'booking:dates-changed',

            getDates(dialog)

        );

        const rate = Number(dialog.dataset.rate);

        if (!dates.valid) {

            updateSummary(dialog, {

                rate,

                days: 0,

                total: 0,

                down: 0,

                balance: 0

            });

            setMessage(

                dialog,

                dates.message || 'Select valid dates.'

            );

            return;
        }

        /* IMMEDIATE LOCAL COST PREVIEW */

        const totalCents =
            Math.round(rate * 100) * dates.days;

        const downCents =
            Math.round(totalCents / 2);

        updateSummary(dialog, {

            rate,

            days: dates.days,

            total: totalCents / 100,

            down: downCents / 100,

            balance: (totalCents - downCents) / 100

        });

        setMessage(

            dialog,

            'Checking vehicle availability...',

            'checking'

        );

        /* AVOID UNNECESSARY REPEATED REQUESTS */

        state.timer = setTimeout(() => {

            checkAvailability(
                dialog,
                dates
            );

        }, 300);
    }

    /* ========================================
       OPEN RESERVATION WINDOW
    ======================================== */

    document.addEventListener('click', event => {

        const button = event.target.closest(
            '[data-open-booking]'
        );

        if (!button) return;

        const dialog = document.getElementById(
            button.dataset.openBooking
        );

        if (!dialog) return;

        const previous = button.closest('dialog');

        if (previous && previous !== dialog) {

            previous.close();
        }

        if (!dialog.open) {

            dialog.showModal();
        }

        handleDateChange(dialog);

        emit(

            dialog,

            'booking:opened',

            {

                carId: dialog.dataset.carId

            }

        );
    });

    /* ========================================
       CLOSE RESERVATION WINDOW
    ======================================== */

    document.addEventListener('click', event => {

        const button = event.target.closest(
            '[data-close-booking]'
        );

        if (button) {

            button.closest('dialog')?.close();
        }
    });

    /* ========================================
       INITIALIZE RESERVATION WINDOWS
    ======================================== */

    document.querySelectorAll(
        '[data-booking-dialog]'
    ).forEach(dialog => {

        const form = dialog.querySelector(
            '[data-booking-form]'
        );

        /* DATE AND PAYMENT CHANGE EVENTS */

        form.addEventListener('change', event => {

            if (
                event.target.name === 'start' ||
                event.target.name === 'end'
            ) {

                handleDateChange(dialog);

            } else if (

                ['payment_type', 'method'].includes(
                    event.target.name
                )

            ) {

                const state = getState(dialog);

                resetReview(dialog);

                if (state.summary) {

                    updateInitialPayment(
                        dialog,
                        state.summary
                    );
                }

                dialog.querySelector(
                    '[data-review-booking]'
                ).disabled =

                    !state.available ||
                    !state.summary;

            }
        });

        /* RESET WHEN MODAL CLOSES */

        dialog.addEventListener('close', () => {

            const state = getState(dialog);

            clearTimeout(state.timer);

            state.controller?.abort();

            state.requestId++;

            state.available = false;

            state.summary = null;

            resetReview(dialog);
        });

        /* ========================================
           FINAL CLIENT-SIDE SUBMISSION CHECK
        ======================================== */

        form.addEventListener('submit', event => {

            const state = getState(dialog);

            const dates = getDates(dialog);

            const reviewed = form.querySelector(
                'input[name="booking_reviewed"]'
            ).value;

            const payment = state.summary

                ? paymentDetails(
                    dialog,
                    state.summary
                )

                : {};

            if (

                !['GCash', 'Maya'].includes(
                    payment.method
                ) ||

                !['down', 'full'].includes(
                    payment.type
                ) ||

                Number(
                    form.elements.reviewed_amount.value
                ) !== payment.amount ||

                reviewed !== '1' ||

                !state.available ||

                !state.summary ||

                dates.start !== state.checkedDates?.start ||

                dates.end !== state.checkedDates?.end

            ) {

                event.preventDefault();

                event.stopPropagation();

                alert(
                    'Please check availability and review your reservation.'
                );

                handleDateChange(dialog);

                return;
            }

            /* PREVENT DUPLICATE SUBMISSION */

            if (form.dataset.submitting === 'true') {

                event.preventDefault();

                return;
            }

            const button = form.querySelector(
                '[data-confirm-booking]'
            );

            button.disabled = true;

            button.textContent =
                'Submitting Reservation...';

            emit(

                dialog,

                'booking:submitted',

                {

                    carId: dialog.dataset.carId,

                    ...dates,

                    ...state.summary

                }

            );
        });
    });

    /* ========================================
       REVIEW RESERVATION EVENT
    ======================================== */

    document.addEventListener('click', event => {

        const button = event.target.closest(
            '[data-review-booking]'
        );

        if (!button) return;

        const dialog = button.closest(
            '[data-booking-dialog]'
        );

        const state = getState(dialog);

        const dates = getDates(dialog);

        if (

            !state.available ||

            !state.summary ||

            dates.start !== state.checkedDates?.start ||

            dates.end !== state.checkedDates?.end

        ) {

            handleDateChange(dialog);

            return;
        }

        const summary = state.summary;

        const payment = paymentDetails(
            dialog,
            summary
        );

        /* VALIDATE PAYMENT SELECTION */

        if (

            !['GCash', 'Maya'].includes(
                payment.method
            ) ||

            !['down', 'full'].includes(
                payment.type
            )

        ) {

            alert(
                'Please select a payment type and method.'
            );

            return;
        }

        /* DISPLAY PAYMENT TYPE */

        setText(

            dialog,

            '[data-booking-payment-type]',

            payment.type === 'down'
                ? '50% Down Payment'
                : 'Full Payment'

        );

        /* DISPLAY PAYMENT METHOD */

        setText(

            dialog,

            '[data-booking-payment-method]',

            payment.method

        );

        /* DISPLAY AMOUNT TO PAY */

        setText(

            dialog,

            '[data-booking-payment-amount]',

            formatMoney(payment.amount)

        );

        dialog.querySelector(
            'input[name="reviewed_amount"]'
        ).value = payment.amount.toFixed(2);

        /* DISPLAY PICKUP DATE */

        setText(

            dialog,

            '[data-review-start]',

            formatDate(dates.start)

        );

        /* DISPLAY RETURN DATE */

        setText(

            dialog,

            '[data-review-end]',

            formatDate(dates.end)

        );

        /* DISPLAY RENTAL DURATION */

        setText(

            dialog,

            '[data-review-days]',

            `${summary.days} day${summary.days === 1 ? '' : 's'}`

        );

        /* DISPLAY TOTAL RENTAL COST */

        setText(

            dialog,

            '[data-review-total]',

            formatMoney(summary.total)

        );

        /* DISPLAY REQUIRED DOWN PAYMENT */

        setText(

            dialog,

            '[data-review-down]',

            formatMoney(summary.down)

        );

        /* DISPLAY REMAINING BALANCE */

        setText(

            dialog,

            '[data-review-remaining]',

            formatMoney(payment.remaining)

        );

        /* MARK RESERVATION AS REVIEWED */

        dialog.querySelector(
            'input[name="booking_reviewed"]'
        ).value = '1';

        dialog.querySelector(
            'input[name="reviewed_total"]'
        ).value = Number(summary.total).toFixed(2);

        /* SWITCH TO REVIEW SECTION */

        dialog.querySelector(
            '[data-booking-selection]'
        ).hidden = true;

        dialog.querySelector(
            '[data-booking-review]'
        ).hidden = false;

        emit(

            dialog,

            'booking:review-opened',

            {

                ...dates,

                ...summary

            }

        );
    });

    /* ========================================
       CHANGE RESERVATION DETAILS
    ======================================== */

    document.addEventListener('click', event => {

        const button = event.target.closest(
            '[data-back-booking]'
        );

        if (!button) return;

        const dialog = button.closest(
            '[data-booking-dialog]'
        );

        handleDateChange(dialog);
    });

    /* ========================================
       BROWSE CAR DATE FILTER EVENTS
    ======================================== */

    document.querySelectorAll(
        '[data-rental-filter]'
    ).forEach(form => {

        const start = form.querySelector(
            'input[name="start"]'
        );

        const end = form.querySelector(
            'input[name="end"]'
        );

        function updateFilterDates() {

            end.min = nextDate(
                start.value || start.min
            );

            if (

                start.value &&

                end.value &&

                end.value <= start.value

            ) {

                end.value = '';
            }

            end.required = Boolean(start.value);

            start.required = Boolean(end.value);
        }

        start.addEventListener(

            'change',

            updateFilterDates

        );

        end.addEventListener(

            'change',

            updateFilterDates

        );

        updateFilterDates();
    });

    /* ========================================
       RESET AFTER BROWSER BACK NAVIGATION
    ======================================== */

    window.addEventListener('pageshow', () => {

        document.querySelectorAll(
            '[data-confirm-booking]'
        ).forEach(button => {

            button.disabled = false;

            button.textContent =
                'Confirm Reservation and Payment';

        });

        document.querySelectorAll(
            '[data-booking-dialog][open]'
        ).forEach(dialog => {

            handleDateChange(dialog);

        });
    });

})();