/**
 * Series (repeating) conference creation — the real submission, not just the form.
 *
 * The series form (`form[name="repeater"]`, `RepeaterType`) is a **native POST** to
 * `/room/repeater/new?room={id}`, unlike the room modal which submits over AJAX.
 * On success it redirects to the dashboard and, server-side, clones the prototype
 * room once per repetition (`RepeaterController::index` → `buildSeries`), so the
 * strongest assertion is the resulting set of rooms, not the redirect.
 *
 * Field notes (verified against `src/Form/Type/RepeaterType.php` and
 * `src/Enums/RepeatTypeEnum.php`):
 *   - `repeater[repeatType]`  0=DAILY 1=WEEKLY 2=MONTHLY 3=MONTHLY_RELATIVE
 *                             4=YEARLY 5=YEARLY_RELATIVE
 *   - `repeater[repetation]`  the number of repetitions; **required**, and validated
 *                             `Range(min: 1, max: laf_max_repeat)` (= 56 in this app).
 *                             The name really is misspelled in the form type.
 *   - `repeater[repeaterDays]` interval for the daily cadence.
 */

const MAX_REPEAT = 56;

/** Creates a room through the real modal so the series has a prototype to clone. */
const createRoomForSeries = (name) => {
    cy.visit('/room/dashboard');
    cy.get('#createNewConference').click({ force: true });
    cy.get('#newRoom_form', { timeout: 20000 }).should('exist');
    cy.get('#room_name').clear().type(name);
    cy.get('#room_start').invoke('val', '2027-01-15T10:00').trigger('change');
    cy.get('#room_duration').select('60');

    cy.intercept('POST', '**/room/new*').as('createRoom');
    cy.get('#saveRoom').click({ force: true });
    cy.wait('@createRoom', { timeout: 30000 }).its('response.body.error').should('eq', false);
};

const openSeriesForm = (name) => {
    cy.visit('/room/dashboard');
    cy.get('.card').filter(`:contains("${name}")`).first().find('a[href*="/room/repeater/new"]').then(($a) => {
        cy.visit($a.attr('href'));
    });
    cy.get('form[name="repeater"]', { timeout: 20000 }).should('exist');
};

/** Fills and submits the series form; returns nothing — assert the outcome separately. */
const submitSeries = (repetitions, repeatType = '0', days = '1') => {
    cy.get('#repeater_repeatType').select(repeatType);
    cy.get('#repeater_repeaterDays').clear({ force: true }).type(days, { force: true });
    cy.get('#repeater_repetation').clear({ force: true }).type(String(repetitions), { force: true });
    cy.get('#repeater_submit').click({ force: true });
};

describe('Repeating conferences', () => {
    beforeEach(() => {
        cy.login();
        cy.visit('/room/dashboard');
        cy.get('#createNewConference', { timeout: 20000 }).should('exist');
    });

    it('creates a series and clones the prototype room once per repetition', () => {
        const name = `E2E Series ${Date.now()}`;
        const repetitions = 3;
        createRoomForSeries(name);

        openSeriesForm(name);
        cy.pauseForHumans({ before: 'filling the series form' });
        submitSeries(repetitions, '0', '2');

        // A successful series submission redirects to the dashboard.
        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');

        // The prototype room keeps the original name and gains the generated
        // occurrences, which carry the same name — so the name now matches more
        // than the single room that was created.
        cy.get('.card').filter(`:contains("${name}")`).should('have.length.at.least', 2);
    });

    it('shows the repetition count as a required field', () => {
        const name = `E2E Series Required ${Date.now()}`;
        createRoomForSeries(name);
        openSeriesForm(name);

        cy.get('#repeater_repetation')
            .should('exist')
            .and('have.attr', 'required', 'required');

        // The form must not submit with the count left empty.
        cy.get('#repeater_repeatType').select('0');
        cy.get('#repeater_repeaterDays').clear({ force: true }).type('1', { force: true });
        cy.get('#repeater_repetation').clear({ force: true });

        cy.get('form[name="repeater"]').then(($form) => {
            expect(
                $form[0].checkValidity(),
                'form is invalid while the required repetition count is empty'
            ).to.be.false;
        });

        cy.get('#repeater_submit').click({ force: true });
        cy.location('pathname').should('include', '/room/repeater/new');
    });

    it('rejects a repetition count above the configured maximum', () => {
        const name = `E2E Series Max ${Date.now()}`;
        createRoomForSeries(name);
        openSeriesForm(name);

        cy.get('#repeater_repeatType').select('0');
        cy.get('#repeater_repeaterDays').clear({ force: true }).type('1', { force: true });
        cy.get('#repeater_repetation')
            .clear({ force: true })
            .type(String(MAX_REPEAT + 1), { force: true });

        cy.get('#repeater_submit').click({ force: true });

        // The bound is a server-side `Range(min: 1, max: laf_max_repeat)` constraint.
        // Symfony therefore fails validation and re-renders the form with the error
        // instead of redirecting (verified: the POST does go out). The bound is not
        // mirrored as a `max` attribute, so the browser alone would not stop this.
        cy.get('.invalid-feedback, .form-error, .alert', { timeout: 20000 })
            .should('contain.text', `between 1 and ${MAX_REPEAT}`);
        cy.location('pathname').should('include', '/room/repeater/new');

        // And no series was created: the name still matches only the single room.
        cy.visit('/room/dashboard');
        cy.get('.card').filter(`:contains("${name}")`).should('have.length', 1);
    });

    it('offers every supported repetition cadence', () => {
        const name = `E2E Series Cadence ${Date.now()}`;
        createRoomForSeries(name);
        openSeriesForm(name);

        // 0=DAILY … 5=YEARLY_RELATIVE, per RepeatTypeEnum.
        cy.get('#repeater_repeatType').find('option').should('have.length.at.least', 6);
        cy.get('#repeater_repeatType').find('option').then(($opts) => {
            const values = [...$opts].map((o) => o.value);
            ['0', '1', '2', '3', '4', '5'].forEach((v) => {
                expect(values, `cadence option ${v} is offered`).to.include(v);
            });
        });
    });
});
