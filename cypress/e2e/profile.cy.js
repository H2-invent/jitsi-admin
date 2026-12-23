/**
 * Profile — personal settings, second email / time zone, and away (standby) mode.
 *
 * The profile panel is a side modal (`#sideModalTR`) opened from the dashboard's
 * settings toggle (`#toggleProfile`, `data-mdb-target="#sideModalTR"`). It hosts
 * the personal settings and two real forms:
 *   - `second_email`  → POST /room/secondEmail/save  (`second_email[secondEmail]`,
 *      `second_email[timeZone]`)
 *   - `hot_standby`   → POST /room/hotstandby/save   (`hot_standby[hotstandbyEnabled]`)
 *
 * The panel is asserted by structure and attributes rather than `be.visible()`:
 * the browser can receive a 0×0 viewport here, which makes visibility assertions
 * meaningless (see cypress/README.md → "Layout assertions and the 0×0 viewport").
 */

const openProfile = () => {
    cy.get('#toggleProfile').click({ force: true });
    cy.get('#sideModalTR', { timeout: 20000 }).should('exist');
};

describe('Profile settings', () => {
    beforeEach(() => {
        cy.login();
        cy.visit('/room/dashboard');
        cy.get('#toggleProfile', { timeout: 20000 }).should('exist');
    });

    it('opens from the dashboard settings toggle', () => {
        cy.get('#toggleProfile').should('have.attr', 'data-mdb-target', '#sideModalTR');
        openProfile();
        cy.pauseForHumans({ before: 'profile panel' });

        cy.get('#sideModalTR').should('contain.text', 'Profile settings');
    });

    it('shows the signed-in account and its time zone', () => {
        openProfile();

        // The panel identifies the account it belongs to. The dev account is
        // jitsi@admin.de; asserting on it proves the panel is bound to the session
        // rather than rendering statically.
        cy.get('#sideModalTR').should('contain.text', 'jitsi@admin.de');
        cy.get('#sideModalTR').should('contain.text', 'Europe/Berlin');
    });

    it('exposes the personal settings sections', () => {
        openProfile();

        cy.get('#headingPersonal').should('exist');
        cy.get('#headingDeputies').should('exist');
        cy.get('#headingTimeaway').should('exist');
        cy.get('#headingIcal').should('exist');
    });

    it('offers the second-email form with an email field and a time zone', () => {
        openProfile();
        cy.pauseForHumans({ before: 'second email form' });

        cy.get('#second_email_secondEmail').should('exist').and('have.attr', 'type', 'text');
        cy.get('#second_email_timeZone').should('exist');
        cy.get('#second_email_submit').should('exist');

        cy.get('#second_email_secondEmail').closest('form')
            .should('have.attr', 'action')
            .and('include', '/room/secondEmail/save');
    });

    it('offers the away/standby toggle as a checkbox', () => {
        openProfile();

        cy.get('#hot_standby_hotstandbyEnabled').should('exist').and('have.attr', 'type', 'checkbox');
        cy.get('#hot_standby_submit').should('exist');
        cy.get('#hot_standby_hotstandbyEnabled').closest('form')
            .should('have.attr', 'action')
            .and('include', '/room/hotstandby/save');
    });

    it('saves the second email and keeps it in the field afterwards', () => {
        const email = `cc-e2e-${Date.now()}@example.com`;

        openProfile();
        cy.get('#second_email_secondEmail', { timeout: 20000 }).should('exist');
        // `force` throughout: the 0×0 viewport makes every element fail Cypress's
        // visibility check even though it is displayed (see the file header).
        cy.get('#second_email_secondEmail').clear({ force: true }).type(email, { force: true });
        cy.pauseForHumans({ before: 'saving the second email' });
        cy.get('#second_email_submit').click({ force: true });

        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');

        // Re-open the panel and prove the value persisted.
        openProfile();
        cy.get('#second_email_secondEmail', { timeout: 20000 }).should('have.value', email);

        // Leave the field as it was found, so later runs start clean.
        cy.get('#second_email_secondEmail').clear({ force: true });
        cy.get('#second_email_submit').click({ force: true });
        cy.location('pathname', { timeout: 30000 }).should('eq', '/room/dashboard');
    });

    it('does not accept an invalid second email address', () => {
        openProfile();
        cy.get('#second_email_secondEmail', { timeout: 20000 }).should('exist');

        // Keep the existing value so the cleanup after this test can restore it.
        cy.get('#second_email_secondEmail').invoke('val').then((original) => {
            cy.get('#second_email_secondEmail').clear({ force: true }).type('not-an-email', { force: true });
            cy.get('#second_email_submit').click({ force: true });

            // Either the server rejects it, or HTML5 validation blocks the submit —
            // in both cases the invalid value must not be persisted.
            cy.visit('/room/dashboard');
            openProfile();
            cy.get('#second_email_secondEmail', { timeout: 20000 }).should('not.have.value', 'not-an-email');

            cy.get('#second_email_secondEmail').clear({ force: true });
            if (original) {
                cy.get('#second_email_secondEmail').type(original, { force: true });
            }
            cy.get('#second_email_submit').click({ force: true });
        });
    });

    it('keeps the profile panel reachable after a reload', () => {
        cy.reload();
        cy.get('#toggleProfile', { timeout: 20000 }).should('exist');
        openProfile();

        cy.get('#sideModalTR').should('contain.text', 'Profile settings');
        cy.get('#second_email_secondEmail').should('exist');
    });
});
