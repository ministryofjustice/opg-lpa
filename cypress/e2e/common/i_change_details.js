import { Then } from '@badeball/cypress-cucumber-preprocessor';

Then('I see {string} prepopulated with the fixture user\'s email', (object) => {
  cy.get('@fixtureUser').then(({ email }) => {
    cy.get('[data-cy=' + object + ']').should('have.value', email);
  });
});
