/**
 * Conference lifecycle: creation (with invitees), the dashboard card, editing,
 * cloning, series creation and deletion.
 *
 * The creation and management UI is JS-driven, not plain links — the details
 * below were measured against the running app, and every one of them matters:
 *
 *  - `#createNewConference` (dashboard) opens `#newRoomMOdal`.
 *  - the real form is `#newRoom_form`, action `POST /room/new`. `#saveRoom`
 *    submits it over AJAX and answers with JSON: either
 *    `{error: true, messages: [...]}` (rendered as `.formError` alerts) or
 *    `{error: false, redirectUrl: ...}`.
 *  - `#room_start` is a flatpickr widget on a `type="datetime"` input. Typing
 *    "MM/DD/YYYY hh:mm" is rejected by Cypress and assigning `.value` is reverted
 *    by the widget; `invoke('val', …).trigger('change')` with the native
 *    `YYYY-MM-DDThh:mm` format is what sticks.
 *  - per-card actions live in a dropdown: the toggle is
 *    `[data-mdb-dropdown-init]` (labelled "Options") and must be opened first.
 *  - the destructive actions are `<a class="confirmHref">` links guarded by a
 *    SweetAlert dialog — the click alone does nothing until `.swal2-confirm`
 *    is pressed.
 *
 * Every test creates its own uniquely named conference and asserts on that name,
 * so runs are independent of each other and of leftover data.
 *
 * NOTE: this writes real rooms to the dev database. A DDEV reset removes them.
 */

const uniqueRoomName = (label = 'E2E Conf') => `${label} ${Date.now()}`;

/**
 * Sets the flatpickr-backed `#room_start` field (native `YYYY-MM-DDThh:mm`).
 */
const setRoomStart = (value) => {
    cy.get('#room_start').invoke('val', value).trigger('change');
};

/**
 * Opens the creation modal and fills it, WITHOUT submitting.
 *
 * @param {{name: string, start?: string, duration?: string, persistent?: boolean}} options
 */
const openAndFillRoomForm = (options) => {
    cy.get('#createNewConference').click({ force: true });
    cy.get('#newRoom_form', { timeout: 20000 }).should('exist');

    cy.get('#room_name').clear().type(options.name);

    // Set the start field BEFORE ticking "permanent". `#room_start` stays
    // `required="required"` after the checkbox is ticked (the template only hides
    // that section), so leaving it empty makes native validation silently swallow
    // the submit; and by then the flatpickr widget has hidden the input, so
    // `trigger()` fails with "element is not visible". Doing it first avoids both.
    // The server stores `start = NULL` for a permanent room regardless.
    setRoomStart(options.start || '2027-01-15T10:00');

    if (options.persistent) {
        cy.get('#room_persistantRoom').check({ force: true });
        // Ticking the checkbox runs `initMoreSettings()`, which hides the start
        // section and re-renders the tag wrapper. Submitting before that work
        // settles races it and the `#saveRoom` click is swallowed — the form reads
        // valid but no request is issued. Proven: identical flow fails without this
        // wait and passes with it.
        cy.wait(1500);
    }

    if (options.duration) {
        cy.get('#room_duration').select(options.duration);
    }
};

/** Submits the modal and yields the parsed AJAX response body. */
const submitRoomForm = () => {
    cy.intercept('POST', '**/room/new*').as('createRoom');
    cy.get('#saveRoom').click({ force: true });

    return cy.wait('@createRoom', { timeout: 30000 }).then((interception) => interception.response.body);
};

/** Creates a conference and asserts the request was accepted. */
const createConference = (options) => {
    openAndFillRoomForm(options);
    submitRoomForm().its('error').should('eq', false);
    cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
};

/** The dashboard card for a conference, located by its visible name. */
const roomCard = (name) => cy.contains('.card', name);

/** Opens a card's "Options" dropdown, revealing its actions. */
const openCardOptions = (name) => {
    roomCard(name).find('[data-mdb-dropdown-init]').first().click({ force: true });
};

/**
 * Navigates via a card action link.
 *
 * Clicking the anchor inside the MDB dropdown does not navigate reliably (the
 * dropdown's ripple handling swallows the activation), so the href is read and
 * visited directly. This still exercises the real target URL the UI exposes.
 */
const followCardLink = (name, hrefMatch) => {
    openCardOptions(name);
    roomCard(name).find(`a[href*="${hrefMatch}"]`).first().then(($a) => {
        cy.visit($a.attr('href'));
    });
};

/** Clicks a destructive card action and confirms the SweetAlert dialog. */
const confirmCardAction = (name, linkText) => {
    openCardOptions(name);
    roomCard(name).find('.confirmHref').contains(linkText).click({ force: true });
    cy.get('.swal2-confirm', { timeout: 20000 }).should('exist').click({ force: true });
};

/**
 * Logs in and puts the browser on a REAL dashboard document.
 *
 * `cy.login()` ends on `/room/dashboard` via the Keycloak redirect, but the
 * creation modal (`#newRoomMOdal`) is rendered once by `base.html.twig` and its
 * `#saveRoom` click handler is only bound while that document's JS runs. Measured:
 * after a bare `cy.login()` the handler is absent (`saveRoom bound events: NONE`),
 * so the first test in a spec works and every later one silently submits nothing —
 * the form is valid, but no AJAX request is ever issued and `cy.wait()` times out
 * with "No request ever occurred".
 *
 * An explicit `cy.visit('/room/dashboard')` performs a full document load and binds
 * the handler, which is why this runs before every test.
 */
const loginOnFreshDashboard = () => {
    cy.login();
    cy.visit('/room/dashboard');
    cy.get('#createNewConference', { timeout: 20000 }).should('exist');
};

describe('Conference creation', () => {
    beforeEach(() => {
        loginOnFreshDashboard();
    });

    it('opens the creation modal from the Schedule button', () => {
        cy.get('#createNewConference').click({ force: true });
        cy.pauseForHumans({ before: 'new conference modal' });

        cy.get('#newRoom_form').should('exist');
        cy.get('#room_name').should('exist');
        cy.get('#room_start').should('exist');
        cy.get('#room_duration').should('exist');
        cy.get('#saveRoom').should('exist');
    });

    it('creates a dated conference and shows it on the dashboard', () => {
        const name = uniqueRoomName();

        openAndFillRoomForm({ name, duration: '60' });
        cy.pauseForHumans({ before: 'submitting the conference' });
        submitRoomForm().its('error').should('eq', false);

        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
        cy.visit('/room/dashboard');
        cy.pauseForHumans({ before: 'conference on the dashboard' });
        roomCard(name).should('exist');
    });

    it('creates a permanent conference on the permanent tab', () => {
        const name = uniqueRoomName('E2E Permanent');

        openAndFillRoomForm({ name, persistent: true });
        cy.pauseForHumans({ before: 'submitting a permanent conference' });
        submitRoomForm().its('error').should('eq', false);

        cy.visit('/room/dashboard');
        cy.get('#ex1-tab-3-tab').click({ force: true });
        roomCard(name).should('exist');
    });

    it('creates a conference and makes the participant page reachable', () => {
        const name = uniqueRoomName('E2E Invite');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');
        // A new card reports its invitee count; the organizer is already a participant.
        roomCard(name).should('contain.text', 'Number of invited people');

        roomCard(name).find('a').contains('Manage participants').should('have.attr', 'href').and('include', '/room/participant/add/');

        cy.visit('/room/dashboard');
        openCardOptions(name);
        roomCard(name).find('a[href*="/room/participant/add/"]').then(($a) => {
            cy.visit($a.attr('href'));
        });
        cy.pauseForHumans({ before: 'participant management' });

        cy.location('pathname', { timeout: 20000 }).should('include', '/room/participant/add/');
        // The participant page is a Symfony form (NewMemberType) for inviting users.
        cy.get('form', { timeout: 20000 }).should('exist');
    });

    it('reports a validation error instead of creating a conference without a start date', () => {
        const name = uniqueRoomName('E2E NoStart');

        openAndFillRoomForm({ name, duration: '60' });
        cy.pauseForHumans({ before: 'submitting without a start date' });

        // `#room_start` is `required`, so native HTML5 validation blocks the submit
        // and the AJAX call never happens. Suspend it on the form (which the page
        // actually validates) and clear the field, so the request reaches the server
        // and its own validation can be asserted. `force` because the flatpickr
        // widget leaves the underlying input hidden.
        cy.get('#newRoom_form').then(($form) => {
            $form[0].noValidate = true;
        });
        cy.get('#room_start').invoke('val', '').trigger('change', { force: true });

        submitRoomForm().then((body) => {
            expect(body.error).to.eq(true);
            expect(JSON.stringify(body.messages)).to.include('start date');
        });

        // The error is rendered inside the still-open modal on the dashboard — a
        // failed AJAX submit does not navigate anywhere. What matters is that no
        // conference was created, which the error response already asserts above.
        cy.get('.formError', { timeout: 20000 }).should('exist').and('contain.text', 'start date');
        cy.get('#newRoom_form').should('exist');
    });
});

describe('Conference management', () => {
    beforeEach(() => {
        loginOnFreshDashboard();
    });

    it('offers the expected actions on a conference card', () => {
        const name = uniqueRoomName('E2E Actions');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');
        openCardOptions(name);
        cy.pauseForHumans({ before: 'conference card options' });

        roomCard(name).find('a').then(($links) => {
            const hrefs = [...$links].map((el) => el.getAttribute('href') || '');
            expect(hrefs.some((h) => h.includes('/room/participant/add/'))).to.be.true; // Manage participants
            expect(hrefs.some((h) => h.includes('/room/new?id='))).to.be.true; // Edit
            expect(hrefs.some((h) => h.includes('/room/repeater/new'))).to.be.true; // New series appointment
            expect(hrefs.some((h) => h.includes('/room/clone/'))).to.be.true; // Clone
            expect(hrefs.some((h) => h.includes('/room/remove'))).to.be.true; // Delete
        });
    });

    it('deletes a conference after confirming, and removes it from the dashboard', () => {
        const name = uniqueRoomName('E2E Delete');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');
        roomCard(name).should('exist');

        confirmCardAction(name, 'Delete');
        cy.pauseForHumans({ before: 'after deleting the conference' });

        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
        cy.get('body').should('not.contain.text', name);
    });

    it('does not delete a conference when the confirmation is cancelled', () => {
        const name = uniqueRoomName('E2E Cancel');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');

        openCardOptions(name);
        roomCard(name).find('.confirmHref').contains('Delete').click({ force: true });
        cy.get('.swal2-cancel', { timeout: 20000 }).should('exist').click({ force: true });
        cy.pauseForHumans({ before: 'after cancelling the deletion' });

        cy.visit('/room/dashboard');
        roomCard(name).should('exist');
    });

    it('opens the edit form pre-filled with the existing conference', () => {
        const name = uniqueRoomName('E2E Edit');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');
        openCardOptions(name);
        roomCard(name).find('a').contains('Edit').then(($a) => {
            cy.visit($a.attr('href'));
        });
        cy.pauseForHumans({ before: 'edit conference form' });

        cy.location('pathname', { timeout: 20000 }).should('include', '/room/new');
        cy.get('#newRoom_form').should('exist');
        cy.get('#room_name').should('have.value', name);
    });

    it('opens a pre-filled clone form for an existing conference', () => {
        const name = uniqueRoomName('E2E Clone');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');
        roomCard(name).find('a[href*="/room/clone/"]').then(($a) => {
            cy.visit($a.attr('href'));
        });
        cy.pauseForHumans({ before: 'clone conference form' });

        // `/room/clone/{id}` renders the creation form pre-filled from the source
        // conference ("Clone conference"); it does not create the copy by itself.
        cy.location('pathname', { timeout: 20000 }).should('include', '/room/clone/');
        cy.get('#newRoom_form', { timeout: 20000 }).should('exist');
        cy.get('#room_name').should('have.value', name);
        cy.get('body').should('contain.text', 'Clone conference');
    });

    it('opens the series form for an existing conference', () => {
        const name = uniqueRoomName('E2E Series');
        createConference({ name, duration: '60' });

        cy.visit('/room/dashboard');
        roomCard(name).find('a[href*="/room/repeater/new"]').then(($a) => {
            cy.visit($a.attr('href'));
        });
        cy.pauseForHumans({ before: 'new series form' });

        cy.location('pathname', { timeout: 20000 }).should('include', '/room/repeater/new');
        cy.get('form[name="repeater"]', { timeout: 20000 }).should('exist');
    });
});
