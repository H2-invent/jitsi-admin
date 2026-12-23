// slowDown registers `cy.pauseForHumans`, which commands.js calls, so it must
// be loaded first.
require('./slowDown');
require('./commands');
