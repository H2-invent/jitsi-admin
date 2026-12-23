/**
 * Login through the real Keycloak identity provider.
 *
 * The application has no local login form: every sign-in is an OAuth2
 * authorization-code flow against Keycloak, so these tests exercise the actual
 * redirect chain, the Keycloak sign-in page and the authenticated dashboard.
 *
 * Credentials come from the DDEV Keycloak addon (documented user
 * `jitsi@admin.de`), overridable via CYPRESS_keycloakUser / CYPRESS_keycloakPassword.
 */

describe('Login', () => {
    it('redirects an unauthenticated visitor from the dashboard to Keycloak', () => {
        cy.visit('/room/dashboard');

        cy.location('host').should('include', ':8443');
        cy.location('pathname').should('include', '/realms/jitsiadmin/protocol/openid-connect/auth');
        cy.location('search').should('include', 'client_id=jitsiadmin');
    });

    it('redirects from /login to the Keycloak sign-in page', () => {
        cy.visit('/login');
        cy.pauseForHumans({ before: 'Keycloak sign-in page' });

        cy.location('host').should('include', ':8443');
        cy.title().should('contain', 'Sign in');
    });

    it('signs in with valid credentials and lands on the dashboard', () => {
        cy.login();

        cy.location('pathname').should('eq', '/room/dashboard');
        cy.get('body').should('be.visible');
        cy.contains('500 Internal Server Error').should('not.exist');
    });

    it('rejects a wrong password and keeps the visitor out of the dashboard', () => {
        cy.visit('/login');
        cy.get('#kc-form-login', { timeout: 20000 }).should('be.visible');
        cy.pauseForHumans({ before: 'typing a wrong password' });
        cy.fillKeycloakForm('jitsi@admin.de', 'definitely-not-the-password');

        // Keycloak re-renders its own form with an error instead of handing an
        // authorization code back to the application.
        cy.get('.pf-c-alert, #input-error, .alert-error', { timeout: 20000 }).should('exist');
        cy.location('pathname').should('not.eq', '/room/dashboard');
    });
});
