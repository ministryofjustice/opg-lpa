import { Given } from '@badeball/cypress-cucumber-preprocessor';
import { signUpThroughMockOneLogin } from './onelogin';

Given(`I sign up standard test user`, () => {
  signUpThroughMockOneLogin(Cypress.env('email'));
});

Given(`I sign up {string} test user`, (name) => {
  // Create unique identifier based on the name
  let identifier =
    '' + new Date().getTime() + Math.floor(Math.random() * 999999999);

  // Create unique email/username based on the identifier
  let user = 'caspertests+' + identifier + '@lpa.opg.service.justice.gov.uk';

  // Store the identifier and username in the cypress session;
  // they can be retrieved using the name+suffix in subsequent tests
  Cypress.env(name + '-identifier', identifier);
  Cypress.env(name + '-user', user);

  signUpThroughMockOneLogin(user);
});
