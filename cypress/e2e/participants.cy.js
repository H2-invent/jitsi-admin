/**
 * Participants — inviting people to a conference.
 *
 * The participant page (`/room/participant/add/{room}`, `attendeeModal.twig`) holds
 * two independent invitation paths:
 *
 *  1. **Bulk e-mail.** The `#bulkInvite` panel (collapsed by default) contains
 *     `form[name="new_member"]` → **POST** `/room/participant/add/{room}`, field
 *     `new_member[member]` (one address per line), submitted by
 *     `#new_member_submit`. On success the controller redirects (302) to
 *     `/room/dashboard` with a success flash — verified, and notably *not* back to
 *     the participant page.
 *  2. **Search-and-pick.** `#searchUser` queries `/room/participant/search` and
 *     fills `#participantUser`; picking an entry POSTs the user id as JSON to
 *     `/room/participant/add_single/{room}` (`roomAddUserSingle`), which answers
 *     `{invalidMember, validMember}`.
 *
 * Only path 1 is driven end-to-end here. Path 2's JS is initialised by the app
 * bundle at load time (`initSearchUser()` in `assets/js/init.js`) and does not
 * attach when the participant markup is fetched as a standalone page — the search
 * field types fine but never issues a request. See the note at the bottom of this
 * file, and cypress/README.md, before trying to extend path 2.
 *
 * Both effects below were confirmed against the database: an invitation creates a
 * `fos_user` row and links it to the room in `rooms_user`.
 */

const uniqueEmail = () => `e2e-invite-${Date.now()}@example.com`;

const createRoom = (name) => {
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

/** Navigates to the room's participant page via the card action, by href. */
const openParticipantPage = (name) => {
    cy.visit('/room/dashboard');
    cy.get('.card').filter(`:contains("${name}")`).first()
        .find('a[href*="/room/participant/add/"]')
        .then(($a) => {
            cy.visit($a.attr('href'));
        });
    cy.get('#atendeeList', { timeout: 20000 }).should('exist');
};

/** The bulk-invite form sits inside a collapsed panel; reveal it before filling. */
const expandBulkInvite = () => {
    cy.get('#bulkInvite', { timeout: 20000 }).then(($panel) => {
        $panel.attr('class', 'collapse show');
    });
    cy.get('#new_member_member').should('exist');
};

/** Fills the bulk-invite form and submits it; the request is aliased `bulkInvite`. */
const sendBulkInvite = (email) => {
    expandBulkInvite();
    cy.get('#new_member_member').clear({ force: true }).type(email, { force: true });
    cy.intercept('POST', '**/room/participant/add/*').as('bulkInvite');
    cy.get('#new_member_submit').click({ force: true });
};

describe('Participants', () => {
    beforeEach(() => {
        cy.login();
        cy.visit('/room/dashboard');
        cy.get('#createNewConference', { timeout: 20000 }).should('exist');
    });

    it('offers an invitation form with a bulk e-mail entry point', () => {
        const name = `E2E Invite UI ${Date.now()}`;
        createRoom(name);
        openParticipantPage(name);
        cy.pauseForHumans({ before: 'participant list and invitation options' });

        // The room's organiser is always listed, and so is a way to re-invite.
        cy.get('#atendeeList').should('contain.text', 'jitsi@admin.de');

        // Search-and-pick entry point.
        cy.get('#searchUser').should('exist');

        // Bulk e-mail entry point. `#new_member_submit` is a <button>, so its label
        // is text content rather than an input `value`.
        cy.get('#new_member_submit')
            .should('exist')
            .and('contain.text', 'Send invitation email');
        cy.get('#new_member_member').should('exist');
        cy.get('form[name="new_member"]')
            .should('have.attr', 'action')
            .and('include', '/room/participant/add/');
    });

    it('sends a bulk invitation and redirects to the dashboard', () => {
        const name = `E2E Bulk ${Date.now()}`;
        const email = uniqueEmail();
        createRoom(name);
        openParticipantPage(name);
        sendBulkInvite(email);
        cy.pauseForHumans({ before: 'sending the bulk invitation' });

        cy.wait('@bulkInvite', { timeout: 30000 }).then((interception) => {
            // A normal form POST: never a 5xx, and on success a 302 to the dashboard.
            expect(interception.response.statusCode, 'bulk invitation must not fail').to.be.lessThan(500);
            expect(interception.response.statusCode, 'bulk invitation redirects').to.eq(302);
            expect(
                interception.response.headers.location,
                'redirect target is the dashboard'
            ).to.include('/room/dashboard');
        });

        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
    });

    it('lists the invited participant in the attendee list afterwards', () => {
        const name = `E2E Attendee ${Date.now()}`;
        const email = uniqueEmail();
        createRoom(name);
        openParticipantPage(name);
        sendBulkInvite(email);

        cy.wait('@bulkInvite', { timeout: 30000 })
            .its('response.statusCode')
            .should('be.lessThan', 500);
        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');

        // Re-open the participant page: the freshly generated address cannot have
        // been listed before, so finding it proves the invitation took effect.
        openParticipantPage(name);
        cy.pauseForHumans({ before: 'attendee list after inviting' });
        cy.get('#atendeeList', { timeout: 20000 }).should('contain.text', email);
    });

    it('KNOWN BUG: submitting the bulk form empty returns HTTP 500 instead of a validation error', () => {
        const name = `E2E Empty Invite ${Date.now()}`;
        createRoom(name);
        openParticipantPage(name);
        expandBulkInvite();

        cy.get('#new_member_member').clear({ force: true });
        cy.intercept('POST', '**/room/participant/add/*').as('emptyInvite');
        cy.get('#new_member_submit').click({ force: true });
        cy.pauseForHumans({ before: 'after submitting an empty invitation form' });

        // Root cause (src/Form/Type/NewMemberType.php + ParticipantController.php:81):
        // `member` is declared `'required' => false`, so an empty submit passes
        // `$form->isValid()` and `$newMembers['member']` is null. That null is passed
        // to `RoomAddService::createParticipants(string $input)`, whose parameter is
        // non-nullable, producing an uncaught TypeError → HTTP 500:
        //
        //   TypeError: App\Service\RoomAddService::createParticipants():
        //   Argument #1 ($input) must be of type string, null given
        //
        // This test pins the current behaviour so a fix is noticed. It should be
        // changed to expect a validation message once `member` is made required.
        cy.wait('@emptyInvite', { timeout: 30000 }).then((interception) => {
            expect(
                interception.response.statusCode,
                'KNOWN BUG: an empty invitation should be a validation error, not a 500'
            ).to.eq(500);
        });
    });

    it('is reachable through a link on the conference card', () => {
        const name = `E2E Reachable ${Date.now()}`;
        createRoom(name);

        // The card's action dropdown holds the participant link; it is hidden until
        // the dropdown opens, so read the href rather than clicking through.
        cy.visit('/room/dashboard');
        cy.get('.card').filter(`:contains("${name}")`).first()
            .find('a[href*="/room/participant/add/"]')
            .should('exist')
            .then(($a) => {
                cy.visit($a.attr('href'));
            });

        cy.location('pathname', { timeout: 20000 }).should('include', '/room/participant/add/');
        cy.get('#atendeeList').should('exist');
    });
});

/**
 * Not covered: picking a participant from the search dropdown.
 *
 * `#searchUser` is driven by `initSearchUser()` (assets/js/init.js), which runs once
 * against the document produced by a full page load. When `/room/participant/add/{room}`
 * is fetched as a standalone document the field accepts typing but issues no request,
 * so the dropdown stays empty and there is nothing to click. In normal use this
 * markup is loaded into an already-initialised page, which is why it works for the
 * user but not for `cy.visit()` on the URL.
 *
 * Asserting it here would mean either asserting nothing meaningful or testing the
 * harness instead of the app, so the endpoint is left to the PHPUnit API tests.
 */
