/**
 * Homepage (English root "/").
 *
 * The homepage is a Twig-rendered marketing page served without authentication.
 * These tests pin the contract that matters to a visitor: the page renders
 * (no 500), the branding is present, the language switch works, and both
 * entry points into the application are reachable.
 */

describe('Homepage', () => {
    beforeEach(() => {
        cy.visit('/');
        cy.pauseForHumans();
    });

    it('responds successfully and renders the document', () => {
        cy.title().should('eq', 'Jitsi Admin');
        cy.get('body').should('be.visible');
        cy.contains('500 Internal Server Error').should('not.exist');
    });

    it('shows the hero heading and subheading', () => {
        // The heading words live in separate spans, so assert on the text of
        // each word instead of the element's raw text content.
        cy.get('.hp-hero-heading .hp-hero-word').should('have.length', 3).then(($words) => {
            const words = [...$words].map((el) => el.textContent.trim());
            expect(words).to.deep.equal(['Online', 'Jitsi', 'Management']);
        });
        cy.get('.hp-hero-subheading').should('be.visible').and('not.be.empty');
    });

    it('shows the navigation brand linking to the homepage', () => {
        cy.get('nav.hp-nav .hp-nav-brand')
            .should('be.visible')
            .and('have.attr', 'href', '/')
            .find('img.hp-nav-logo')
            .should('have.attr', 'src', '/logo.png')
            .and('have.attr', 'alt', 'Jitsi Admin');
    });

    it('renders the marketing content sections', () => {
        cy.get('section#features').should('exist');
        cy.contains('h2.hp-section-heading', 'Conferences made easy').should('be.visible');
        cy.get('.hp-feature-card').should('have.length.at.least', 1);
    });

    it('offers a Login link that leads towards the application', () => {
        cy.get('nav.hp-nav').find('a.btn').contains('Login').should('have.attr', 'href', '/room/dashboard');
    });

    it('offers a Register link pointing at the registration entry point', () => {
        cy.get('nav.hp-nav').find('a.btn').contains('Register').should('have.attr', 'href', '/register');
    });

    it('switches to the German homepage via the language menu', () => {
        cy.get('#langToggle').click();
        cy.pauseForHumans({ before: 'opening the language menu' });
        cy.get('.hp-lang-menu').find('a').contains('Deutsch').click();
        cy.pauseForHumans({ before: 'switching to German' });

        cy.location('pathname').should('eq', '/de/');
        cy.get('.hp-hero-heading').should('be.visible');
        cy.title().should('eq', 'Jitsi Admin');
    });

    it('shows the footer with the language switch back to English', () => {
        cy.get('footer.hp-footer').should('be.visible');
        cy.get('footer.hp-footer').should('contain.text', 'H2-Invent');
        cy.get('footer.hp-footer').find('a').contains('English').should('have.attr', 'href', '/');
    });
});
