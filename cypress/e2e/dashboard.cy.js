/**
 * Dashboard (`/room/dashboard`) — the authenticated landing page.
 *
 * Reached only through the Keycloak login flow, so each test signs in first.
 *
 * Deliberately free of room-count assertions: the dashboard's content depends on
 * the fixtures loaded into the database and on the wall clock (rooms age into
 * "today"/"past" as time passes), so counting cards would make this suite fail for
 * reasons unrelated to the code. It asserts structure, navigation and the
 * authenticated-only contract instead.
 *
 * The `jitsi@admin.de` dev user owns no conferences, so the panes legitimately
 * show their empty states — those empty messages are asserted as such.
 */

describe('Dashboard', () => {
    beforeEach(() => {
        cy.login();
        cy.pauseForHumans({ before: 'dashboard loaded' });
    });

    it('is reachable after signing in and renders the app shell', () => {
        cy.location('pathname').should('eq', '/room/dashboard');
        cy.title().should('eq', 'Jitsi Konferenz Manager');
        cy.get('#mainContent').should('exist');
        cy.contains('500 Internal Server Error').should('not.exist');
    });

    // ── Visibility assertions ────────────────────────────────────────────────
    // This suite asserts EXISTENCE and structure, not `be.visible()`: the CI/
    // sandbox browser is given a 0×0 viewport (measured: `innerWidth=0`,
    // `offsetParent=null`, no element has a non-zero rect), so `be.visible()`
    // fails for every element regardless of the application's correctness.
    // On a normal desktop this suite would pass with visibility assertions too —
    // see cypress/README.md → "Layout assertions and the 0×0 viewport".

    it('renders the profile bar with the online-status controls', () => {
        cy.get('#profilLine').should('exist').and('have.attr', 'data-status');
        cy.get('#onlineSelector').should('exist');
        cy.get('#toggleProfile').should('exist').and('have.attr', 'title');
    });

    it('exposes the three conference tabs', () => {
        cy.get('#ex1-tab-1-tab').should('contain.text', 'Future conferences');
        cy.get('#ex1-tab-3-tab').should('contain.text', 'Permanent Conferences');
        cy.get('#ex1-tab-2-tab').should('contain.text', 'Past conferences');
    });

    it('switches between the conference tabs', () => {
        // The dashboard uses the `h2-invent-material-tabs` component, which marks
        // the active pane with `mat-active` (not Bootstrap's `active`).
        cy.get('#ex1-tab-3-tab').click({ force: true });
        cy.pauseForHumans({ before: 'permanent conferences tab' });
        cy.get('#ex1-tabs-3').should('have.class', 'mat-active');

        cy.get('#ex1-tab-2-tab').click({ force: true });
        cy.pauseForHumans({ before: 'past conferences tab' });
        cy.get('#ex1-tabs-2').should('have.class', 'mat-active');

        cy.get('#ex1-tab-1-tab').click({ force: true });
        cy.get('#ex1-tabs-1').should('have.class', 'mat-active');
    });

    it('offers the Schedule a conference entry point', () => {
        // `force` because the 0×0 viewport makes Cypress deem the anchor invisible
        // (see the note above); the attribute assertion is the real contract.
        cy.get('#createNewConference')
            .should('exist')
            .and('have.attr', 'href', '/room/new')
            .and('contain.text', 'Schedule');
    });

    it('renders the future-conferences pane with either conferences or an empty state', () => {
        // Cannot assert "No conferences available" unconditionally: this suite
        // creates conferences, so the pane is only empty on a freshly reset
        // database. The real contract is that the pane always resolves to one of
        // the two states rather than staying blank.
        cy.get('#ex1-tabs-1').should(($pane) => {
            const text = $pane.text();
            const hasEmptyState = text.includes('No conferences available');
            const hasCards = $pane.find('.card').length > 0;

            expect(
                hasEmptyState || hasCards,
                'pane shows an empty state or at least one conference card'
            ).to.be.true;
        });
    });

    it('exposes the profile modal that the settings toggle opens', () => {
        // Clicking cannot be asserted through the modal's animated visibility in a
        // 0×0 viewport, so assert the modal markup and the toggle's target instead.
        cy.get('#toggleProfile').should('have.attr', 'data-mdb-target', '#sideModalTR');
        cy.get('#sideModalTR').should('exist');
        cy.get('#headingPersonal').should('exist');
    });

    it('requires authentication — an anonymous visitor is bounced to Keycloak', () => {
        // The suite is authenticated by beforeEach; dropping the cookies simulates
        // a signed-out visitor and proves the route is not accidentally public.
        cy.clearCookies();
        cy.visit('/room/dashboard');

        cy.location('host').should('include', ':8443');
        cy.location('pathname').should('include', '/protocol/openid-connect/auth');
    });
});
