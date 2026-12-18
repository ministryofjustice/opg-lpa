import { Then } from '@badeball/cypress-cucumber-preprocessor';

Then(`I can see popup`, () => {
  // in ideal world we should look for data-cy=popup but this is not simple to implement
  cy.get('[data-cy=popup]');
});

Then(`I cannot see popup`, () => {
  cy.get('[data-cy=popup]').should('not.exist');
});

Then(`the {string} topic heading is in view in the popup`, (topic) => {
  cy.get('[data-cy=popup]').then(($popup) => {
    const popup = $popup[0].getBoundingClientRect();
    cy.get(`#topic-${topic} h2`)
      .first()
      .should(($heading) => {
        const heading = $heading[0].getBoundingClientRect();
        expect(heading.top).to.be.at.least(popup.top);
        expect(heading.bottom).to.be.at.most(popup.bottom);
      });
  });
});
