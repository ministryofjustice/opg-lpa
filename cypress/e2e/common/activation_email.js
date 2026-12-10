import { Then } from '@badeball/cypress-cucumber-preprocessor';
import { openEmailAndVisitLink } from '../../support/reset_link';

Then(`I use password reset email to visit the link`, () => {
  openEmailAndVisitLink('passwordreset', Cypress.env('email'));
});
