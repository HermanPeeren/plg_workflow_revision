/**
 * What Restricted FS (system/restrictedfs 1.4.0, set up by tools/setup-test-site.php to jail
 * the Authors group) does and does not restrict, seen through the media manager's API on the
 * site. The findings are in docs/images.md.
 */
describe('Restricted FS, as the revision plugin meets it', () => {
  let site;

  const api = (path) => `/index.php?option=com_media&format=json&mediatypes=0,1,2,3&task=api.files&path=${encodeURIComponent(path)}`;

  const files = (path) => cy.request({ url: api(path), failOnStatusCode: false }).then((response) => ({
    status: response.status,
    message: response.body?.message ?? '',
    names: Array.isArray(response.body?.data) ? response.body.data.map((item) => item.name) : null,
  }));

  before(() => {
    cy.setupSite().then((ids) => {
      site = ids;
    });
  });

  it('jails an author: the local images are gone, only their own folder is there', () => {
    cy.loginToSite('author');

    files('local-images:/').then((result) => {
      expect(result.status).to.eq(500);
      expect(result.message).to.contain('Media Provider not found');
    });
    files('restrictedfs-author:/').its('status').should('eq', 200);
    files('restrictedfs-author:/../../headers/').its('status').should('eq', 400);
    files('restrictedfs-publisher:/').its('status').should('eq', 500);
  });

  it('does not jail someone outside the jailed groups, but gives them a folder too', () => {
    cy.loginToSite('publisher');

    files('local-images:/').then((result) => {
      expect(result.status).to.eq(200);
      expect(result.names).to.include('headers');
    });
    // Restricted FS registers its provider for everybody: the publisher also has one.
    files('restrictedfs-publisher:/').its('status').should('eq', 200);
    cy.siteState('file', 'images/users/publisher').its('exists').should('eq', true);
  });

  it('only acts in the media manager: an article may still show any image', () => {
    cy.loginToSite('author');
    cy.visit(`/index.php?option=com_content&view=article&id=${site.articles.main}&catid=${site.categories.Manual}`);
    cy.get('.com-content-article img[src*="images/joomla_black.png"]').should('exist');
  });
});
