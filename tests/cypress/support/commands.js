/**
 * Sign in to the administrator, once per spec run.
 *
 * The credentials come from `cypress.env.json`, which is git-ignored, and are
 * never written into a spec. `cy.session` caches the cookies, so the login
 * form is filled in once rather than before every test.
 */
Cypress.Commands.add('loginToAdmin', () => {
  const user = Cypress.env('adminUser');
  const password = Cypress.env('adminPassword');

  cy.session(
    ['joomla-admin', user],
    () => {
      cy.visit('/administrator/index.php');

      cy.get('#mod-login-username').type(user);
      cy.get('#mod-login-password').type(password, { log: false });
      cy.get('#btn-login-submit').click();

      cy.get('#sidebarmenu, .header', { timeout: 20000 }).should('exist');
    },
    {
      validate() {
        cy.request('/administrator/index.php').its('status').should('eq', 200);
      },
    },
  );
});

/**
 * Sign in to the site as one of the test users of tools/setup-test-site.php
 * (author, author2, publisher), with the testPassword of cypress.env.json.
 */
Cypress.Commands.add('loginToSite', (username) => {
  cy.session(
    ['joomla-site', username],
    () => {
      cy.visit('/index.php?option=com_users&view=login');
      cy.get('#username').type(username);
      cy.get('#password').type(Cypress.env('testPassword'), { log: false });
      cy.get('#com-users-login__form button[type="submit"]').click();
      cy.get('input[name="task"][value="user.logout"]', { timeout: 20000 }).should('exist');
    },
  );
});

/**
 * Set up the workflows, categories, users, plugin options and test articles the specs
 * need (tools/setup-test-site.php) and yield their IDs. Starts the test articles afresh.
 */
Cypress.Commands.add('setupSite', () => cy.exec('php tools/setup-test-site.php', { timeout: 60000 }).then((result) => JSON.parse(result.stdout)));

/**
 * The state of the site, read from the database (tests/cypress/tools/state.php).
 */
Cypress.Commands.add('siteState', (...args) => cy.exec(`php tests/cypress/tools/state.php ${args.map((a) => `"${String(a).replace(/"/g, '\\"')}"`).join(' ')}`)
  .then((result) => JSON.parse(result.stdout)));

/**
 * Choose a value in a select, also one that is hidden behind a fancy-select.
 */
Cypress.Commands.add('chooseOption', (selector, value) => {
  cy.get(selector).then(($select) => {
    const select = $select[0];
    const values = [].concat(value).map(String);

    Array.from(select.options).forEach((option) => {
      option.selected = values.includes(option.value);
    });

    select.dispatchEvent(new Event('change', { bubbles: true }));
  });
});

/**
 * Run a toolbar task (article.apply, plugin.save, ...) as the toolbar button does,
 * and wait for the next page.
 */
Cypress.Commands.add('submitTask', (task) => {
  // Mark this page, so we know when the next one has loaded.
  cy.window().then((win) => {
    win.beforeSubmit = true;
    win.Joomla.submitbutton(task);
  });
  cy.window({ timeout: 20000 }).should((win) => {
    expect(win.beforeSubmit).to.be.undefined;
    expect(win.document.readyState).to.eq('complete');
  });
});

/**
 * Run a transition on one article from the articles list, as its stage button does:
 * the article itself is not saved.
 */
Cypress.Commands.add('runTransitionFromList', (articleId, transitionId) => {
  cy.visit(`/administrator/index.php?option=com_content&view=articles&filter[search]=id:${articleId}&filter[published]=*`);
  cy.get('#cb0').should('have.value', String(articleId));
  cy.window().then((win) => {
    win.beforeSubmit = true;
    win.document.getElementById('adminForm').transition_id.value = String(transitionId);
    win.Joomla.listItemTask('cb0', 'articles.runTransition');
  });
  cy.window({ timeout: 20000 }).should((win) => {
    expect(win.beforeSubmit).to.be.undefined;
    expect(win.document.readyState).to.eq('complete');
  });
});
