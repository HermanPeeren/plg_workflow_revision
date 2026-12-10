/**
 * The Workflow - Revision plugin on a real site, the whole cycle.
 *
 * tools/setup-test-site.php gives the site a workflow "Revision [test]" (Draft → Published
 * → Revision Draft → Revision Review), users author / author2 (Authors, jailed by
 * Restricted FS) and publisher, and test articles. The author starts a revision on the
 * frontend, edits the draft and submits it; the administrator approves it.
 */
describe('Workflow - Revision', () => {
  let site;
  let copyId;

  before(() => {
    cy.setupSite().then((ids) => {
      site = ids;
    });
  });

  const articleUrl = (id) => `/index.php?option=com_content&view=article&id=${id}&catid=${site.categories.Manual}`;
  const myArticlesUrl = '/index.php?option=com_ajax&group=workflow&plugin=revision&format=html&task=list';

  const setEditorText = (html) => {
    cy.window().then((win) => {
      win.Joomla.editors.instances.jform_articletext.setValue(html);
    });
  };

  describe('the plugin form', () => {
    beforeEach(() => {
      cy.loginToAdmin();
    });

    it('refuses a workflow that is both included and excluded', () => {
      cy.siteState('plugin').then((plugin) => {
        cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${plugin.extension_id}`);
        cy.get('#jform_params_workflows_included option').should('contain.text', 'Revision [test]');
        cy.chooseOption('#jform_params_workflows_included', [site.workflow]);
        cy.chooseOption('#jform_params_workflows_excluded', [site.workflow]);
        cy.submitTask('plugin.apply');

        cy.get('#system-message-container').should('contain.text', 'cannot be both included and excluded');
        cy.get('#system-message-container').should('contain.text', 'Revision [test]');

        // Nothing was stored.
        cy.siteState('plugin').its('params').should('not.contain', `"workflows_included":["${site.workflow}"]`);

        cy.submitTask('plugin.cancel');
      });
    });

    it('offers the revision action in the transition form of an included workflow only', () => {
      const start = site.transitions['Start revision [test]'];
      cy.visit(`/administrator/index.php?option=com_workflow&task=transition.edit&id=${start}&workflow_id=${site.workflow}&extension=com_content.article`);
      cy.get('#jform_options_revision_category').should('have.value', 'draft');
      cy.submitTask('transition.cancel');

      const basic = site.transitions['Start revision [basic]'];
      // The transitions list of that workflow first: com_workflow keeps the workflow in the session.
      cy.visit('/administrator/index.php?option=com_workflow&view=transitions&workflow_id=1&extension=com_content.article');
      cy.visit(`/administrator/index.php?option=com_workflow&task=transition.edit&id=${basic}&workflow_id=1&extension=com_content.article`);
      cy.get('#jform_title').should('exist');
      cy.get('#jform_options_revision_category').should('not.exist');
      cy.submitTask('transition.cancel');
    });
  });

  describe('who sees the Revise button', () => {
    it('is not shown to a guest', () => {
      cy.visit(articleUrl(site.articles.main));
      cy.get('.page-header').should('contain.text', 'Revision article [test]');
      cy.get('.plg-workflow-revision').should('not.exist');
    });

    it('is not shown to another author, who cannot start one by posting either', () => {
      cy.loginToSite('author2');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.page-header').should('contain.text', 'Revision article [test]');
      cy.get('.plg-workflow-revision').should('not.exist');

      // Their own article has the button.
      cy.visit(articleUrl(site.articles.author2));
      cy.get('.plg-workflow-revision-start button').should('be.visible');

      // A forged request for the other article is refused.
      cy.visit(articleUrl(site.articles.author2));
      cy.get('.plg-workflow-revision-start input[name="id"]').invoke('val', String(site.articles.main));
      cy.get('.plg-workflow-revision-start button').click();
      cy.get('#system-message-container').should('contain.text', 'Only the author of this article may revise it.');
      cy.siteState('revision', site.articles.main).should('eq', null);
    });

    it('refuses a request without the form token', () => {
      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-start input[type="hidden"][value="1"]').not('[name="id"]').invoke('remove');
      cy.get('.plg-workflow-revision-start button').click();
      cy.get('#system-message-container').should('contain.text', 'token');
      cy.siteState('revision', site.articles.main).should('eq', null);
    });
  });

  describe('the Edit link is replaced by the Revise button', () => {
    const editLinkOf = (id) => `a[href*="task=article.edit"][href*="a_id=${id}"]`;

    it('is gone from a published article in the workflow, on its page and in its category, also for a publisher', () => {
      cy.loginToSite('publisher');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.page-header').should('contain.text', 'Revision article [test]');
      cy.get(editLinkOf(site.articles.main)).should('not.exist');

      cy.visit(`/index.php?option=com_content&view=category&id=${site.categories.Manual}`);
      cy.get('body').should('contain.text', 'Revision article [test]');
      cy.get(editLinkOf(site.articles.main)).should('not.exist');
      cy.get(editLinkOf(site.articles.author2)).should('not.exist');
    });

    it('stays outside the workflows of the plugin', () => {
      cy.loginToSite('publisher');
      cy.visit(`/index.php?option=com_content&view=article&id=${site.articles.other}&catid=${site.categories.Other}`);
      cy.get('.page-header').should('contain.text', 'Other article [test]');
      cy.get(editLinkOf(site.articles.other)).should('exist');
    });

    it('stays when Replace the Edit Link is off', () => {
      cy.siteState('params', JSON.stringify({ replace_edit_link: '0' }));
      cy.loginToSite('publisher');
      cy.visit(articleUrl(site.articles.main));
      cy.get(editLinkOf(site.articles.main)).should('exist');
      cy.siteState('params', JSON.stringify({ replace_edit_link: '1' }));
    });

    it('the author gets the Revise button without any template override', () => {
      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-start button').should('have.length', 1).and('contain.text', 'Revise');
      cy.get(editLinkOf(site.articles.main)).should('not.exist');
    });
  });

  describe('a revision, start to end', () => {
    it('the author starts a revision with the Revise button and gets the draft in the editor', () => {
      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-start button').click();

      cy.location('search').should('contain', 'layout=edit');
      cy.get('#jform_title').should('have.value', 'Revision article [test]');
      cy.get('#system-message-container').should('contain.text', 'A revision of item');

      cy.siteState('revision', site.articles.main).then((revision) => {
        expect(revision).not.to.eq(null);
        copyId = Number(revision.copy_id);
        expect(Number(revision.original_stage_id)).to.eq(site.stages.Published);
        expect(Number(revision.created_by)).to.eq(site.users.author);

        cy.siteState('article', copyId).then((copy) => {
          const folder = `images/users/author/revision-${site.articles.main}`;

          expect(Number(copy.catid)).to.eq(site.categories.Draft);
          expect(Number(copy.state)).to.eq(0);
          expect(Number(copy.featured)).to.eq(0);
          expect(copy.frontpage).to.eq(0);
          expect(Number(copy.stage_id)).to.eq(site.stages['Revision Draft']);
          expect(Number(copy.created_by)).to.eq(site.users.author);
          expect(copy.alias).to.eq('revision-article-test-revision');
          expect(copy.tags.map(Number)).to.deep.eq([site.tag]);
          expect(copy.fields).to.deep.eq(['original note']);
          expect(copy.asset).not.to.eq(null);

          // The media outside the author's folder are copied into it, the draft refers to the copies.
          const images = JSON.parse(copy.images);
          expect(images.image_intro).to.eq(`${folder}/headers/blue-flower.jpg#joomlaImage://local-${folder}/headers/blue-flower.jpg?width=700&height=180`);
          expect(images.image_fulltext).to.contain(`${folder}/headers/walden-pond.jpg`);
          expect(copy.introtext).to.contain(`src="${folder}/joomla_black.png"`);
          expect(copy.introtext).to.contain(`data-path="local-images:/users/author/revision-${site.articles.main}/joomla_black.png"`);
          expect(copy.fulltext).to.contain(`href="${folder}/powered_by.png"`);
          expect(copy.fulltext).to.contain('src="https://www.joomla.org/images/logo.png"');

          cy.siteState('file', `${folder}/headers/blue-flower.jpg`).its('exists').should('eq', true);
          cy.siteState('file', `${folder}/joomla_black.png`).its('exists').should('eq', true);
        });
      });

      // The original stays as it was: published, featured, in its stage and category.
      cy.siteState('article', site.articles.main).then((original) => {
        expect(Number(original.state)).to.eq(1);
        expect(Number(original.featured)).to.eq(1);
        expect(original.frontpage).to.eq(1);
        expect(Number(original.stage_id)).to.eq(site.stages.Published);
        expect(Number(original.catid)).to.eq(site.categories.Manual);
        expect(JSON.parse(original.images).image_intro).to.contain('images/headers/blue-flower.jpg');
      });
    });

    it('the article page and My articles now offer to continue the revision', () => {
      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-continue').should('have.attr', 'href').and('contain', `a_id=${copyId}`);

      cy.visit(myArticlesUrl);
      cy.get('h1').should('contain.text', 'My Articles');
      cy.get(`.plg-workflow-revision-drafts tr[data-copy="${copyId}"]`).should('exist');
      cy.get(`.plg-workflow-revision-articles tr[data-id="${site.articles.main}"]`).should('contain.text', 'Continue your revision');
      cy.get(`.plg-workflow-revision-articles tr[data-id="${site.articles.conflict}"] button`).should('contain.text', 'Revise');
    });

    it('a second revision of the same article is refused', () => {
      cy.loginToAdmin();
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.main}`);
      cy.get('#system-message-container').should('contain.text', 'can only change through its revision');
      cy.siteState('checkin', site.articles.main);
      cy.runTransitionFromList(site.articles.main, site.transitions['Start revision [test]']);
      cy.get('#system-message-container').should('contain.text', 'already in revision');
      cy.siteState('revision', site.articles.main).its('copy_id').then((id) => expect(Number(id)).to.eq(copyId));
    });

    it('the original is locked: it cannot be saved, or changed by another transition, also not by a Super User', () => {
      cy.loginToAdmin();
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.main}`);
      cy.get('#jform_title').clear().type('Changed during the revision [test]');
      cy.submitTask('article.apply');
      cy.get('#system-message-container').should('contain.text', 'can only change through its revision');
      cy.siteState('article', site.articles.main).its('title').should('eq', 'Revision article [test]');
      cy.siteState('checkin', site.articles.main);

      // "Discard revision" goes from any stage and trashes.
      cy.runTransitionFromList(site.articles.main, site.transitions['Discard revision [test]']);
      cy.get('#system-message-container').should('contain.text', 'can only change through its revision');
      cy.siteState('article', site.articles.main).then((original) => {
        expect(Number(original.state)).to.eq(1);
        expect(Number(original.stage_id)).to.eq(site.stages.Published);
      });
      cy.siteState('revision', site.articles.main).its('copy_id').then((id) => expect(Number(id)).to.eq(copyId));

    });

    it('the author edits the draft and submits it for review', () => {
      cy.loginToSite('author');
      cy.visit(`/index.php?option=com_content&task=article.edit&a_id=${copyId}`);
      cy.get('#jform_title').clear().type('Revised article [test]');
      setEditorText('<p>The revised intro. <img src="images/users/author/revision-' + site.articles.main + '/joomla_black.png" alt="Joomla"></p>');
      cy.get('#jform_transition option').should('contain.text', 'Submit revision [test]');
      cy.chooseOption('#jform_transition', site.transitions['Submit revision [test]']);
      cy.window().then((win) => {
        win.Joomla.submitbutton('article.save');
      });
      cy.get('#system-message-container', { timeout: 20000 }).should('contain.text', 'Article saved');

      cy.siteState('article', copyId).then((copy) => {
        expect(copy.title).to.eq('Revised article [test]');
        expect(Number(copy.catid)).to.eq(site.categories.Review);
        expect(Number(copy.stage_id)).to.eq(site.stages['Revision Review']);
        expect(copy.tags.map(Number)).to.deep.eq([site.tag]);
        expect(copy.versions.length).to.be.greaterThan(0);
      });
    });

    it('the author cannot change the draft once it is in review, even with "edit own" there', () => {
      cy.siteState('editown', `${site.categories.Review},1`);
      cy.siteState('checkin', copyId);
      cy.loginToSite('author');
      cy.visit(`/index.php?option=com_content&task=article.edit&a_id=${copyId}`);
      cy.get('#jform_title').clear().type('Changed after review [test]');
      cy.window().then((win) => {
        win.Joomla.submitbutton('article.save');
      });
      cy.get('#system-message-container', { timeout: 20000 }).should('contain.text', 'gone to review');
      cy.siteState('article', copyId).its('title').should('eq', 'Revised article [test]');
      cy.siteState('checkin', copyId);
      cy.siteState('editown', `${site.categories.Review},0`);
    });

    it('an ordinary publishing transition cannot publish the draft as an article of its own', () => {
      cy.loginToAdmin();
      cy.runTransitionFromList(copyId, site.transitions['Force publish [test]']);
      cy.get('#system-message-container').should('contain.text', 'is a revision draft');
      cy.siteState('article', copyId).then((copy) => {
        expect(Number(copy.state)).to.eq(0);
        expect(Number(copy.stage_id)).to.eq(site.stages['Revision Review']);
      });
    });

    it('the publisher approves: the draft is copied back and deleted, its history moved', () => {
      cy.siteState('article', site.articles.main).its('versions').then((before) => {
        cy.siteState('article', copyId).its('versions').then((draftVersions) => {
          cy.loginToAdmin();
          cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copyId}`);
          cy.get('#system-message-container').should('contain.text', 'This is a revision draft');
          cy.chooseOption('#jform_transition', site.transitions['Approve revision [test]']);
          cy.submitTask('article.save');
          cy.get('#system-message-container').should('contain.text', 'The revision was copied to item');

          cy.siteState('article', copyId).should('eq', null);
          cy.siteState('revision', site.articles.main).should('eq', null);

          cy.siteState('article', site.articles.main).then((original) => {
            expect(original.title).to.eq('Revised article [test]');
            expect(original.introtext).to.contain('The revised intro.');
            expect(original.alias).to.eq('revision-article-test');
            expect(Number(original.catid)).to.eq(site.categories.Manual);
            expect(Number(original.state)).to.eq(1);
            expect(Number(original.featured)).to.eq(1);
            expect(original.frontpage).to.eq(1);
            expect(Number(original.stage_id)).to.eq(site.stages.Published);
            expect(Number(original.created_by)).to.eq(site.users.author);
            expect(original.tags.map(Number)).to.deep.eq([site.tag]);
            expect(original.fields).to.deep.eq(['original note']);

            // Copy-back keeps the image paths as they are in the draft (see docs/images.md).
            expect(JSON.parse(original.images).image_intro).to.contain(`images/users/author/revision-${site.articles.main}/headers/blue-flower.jpg`);

            // Its own versions, the draft's versions, and a new current one.
            // (Plus one when saving the approval form made a last version of the draft.)
            expect(original.versions.length).to.be.within(before.length + draftVersions.length + 1, before.length + draftVersions.length + 2);
            const current = original.versions.filter((v) => Number(v.is_current) === 1);
            expect(current).to.have.length(1);
            expect(current[0].version_note).to.contain('Revision approved');

            // A version of the draft no longer points to the draft category.
            original.versions.forEach((version) => {
              const data = JSON.parse(version.version_data);
              if (data.catid !== undefined) {
                expect(Number(data.catid)).to.eq(site.categories.Manual);
              }
              if (data.id !== undefined) {
                expect(Number(data.id)).to.eq(site.articles.main);
              }
              // Core's history screens fail on a top-level JSON array: an empty "tags" is {}.
              Object.entries(data).forEach(([column, value]) => {
                expect(Array.isArray(value), `${column} of version ${version.version_id}`).to.eq(false);
              });
            });

            // Links with the site's path in front: from /administrator/ on, for cy.visit.
            const fromAdministrator = (url) => url.substring(url.indexOf('/administrator/'));

            // The history screens open every version, and compare an old one with a moved one.
            const moved = draftVersions.map((v) => Number(v.version_id));
            const old = Number(before[0].version_id);

            // The history screen wants the form token, as the Versions button sends it.
            cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.main}`);
            cy.window().then((win) => win.Joomla.getOptions('csrf.token')).then((token) => {
              cy.siteState('checkin', site.articles.main);
              cy.visit(`/administrator/index.php?option=com_contenthistory&view=history&layout=modal&tmpl=component&item_id=com_content.article.${site.articles.main}&${token}=1`);
            });
            cy.get('[data-url*="view=compare"]').invoke('attr', 'data-url').then((compareUrl) => {
              cy.get('a.save-date[data-url]').each(($link) => {
                cy.visit(fromAdministrator($link.attr('data-url')), { failOnStatusCode: false });
                cy.get('body').should('not.contain.text', 'str_starts_with').and('not.contain.text', 'must be of type');
                cy.get('table').should('exist');
              });

              cy.visit(fromAdministrator(`${compareUrl}&id1=${old}&id2=${moved[0]}`), { failOnStatusCode: false });
              cy.get('body').should('not.contain.text', 'str_starts_with').and('not.contain.text', 'must be of type');
              cy.get('table').should('exist');
            });
          });
        });
      });
    });

    it('the revised article is shown on the site', () => {
      cy.visit(articleUrl(site.articles.main));
      cy.get('.page-header').should('contain.text', 'Revised article [test]');
      cy.get('.com-content-article').should('contain.text', 'The revised intro.');
    });
  });

  describe('when the original changed during the revision', () => {
    it('refuses the first approval, copies back on the second', () => {
      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.conflict));
      cy.get('.plg-workflow-revision-start button').click();
      cy.get('#jform_title').should('exist');

      cy.siteState('revision', site.articles.conflict).then((revision) => {
        const copy = Number(revision.copy_id);

        cy.siteState('checkin', copy);
        cy.siteState('touch', site.articles.conflict);

        cy.loginToAdmin();
        cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copy}`);
        cy.chooseOption('#jform_transition', site.transitions['Submit revision [test]']);
        cy.submitTask('article.save');

        cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copy}`);
        cy.chooseOption('#jform_transition', site.transitions['Approve revision [test]']);
        cy.submitTask('article.save');
        cy.get('#system-message-container').should('contain.text', 'after its revision started');
        cy.siteState('article', copy).its('stage_id').then((stage) => expect(Number(stage)).to.eq(site.stages['Revision Review']));

        cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copy}`);
        cy.chooseOption('#jform_transition', site.transitions['Approve revision [test]']);
        cy.submitTask('article.save');
        cy.get('#system-message-container').should('contain.text', 'The revision was copied to item');
        cy.siteState('article', copy).should('eq', null);
        cy.siteState('revision', site.articles.conflict).should('eq', null);
      });
    });
  });

  describe('ending a revision without approval', () => {
    it('trashing the draft ends the revision; the original is untouched', () => {
      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.author2));
      cy.get('.plg-workflow-revision').should('not.exist');

      cy.loginToSite('author2');
      cy.visit(articleUrl(site.articles.author2));
      cy.get('.plg-workflow-revision-start button').click();
      cy.get('#jform_title').should('exist');

      cy.siteState('revision', site.articles.author2).then((revision) => {
        const copy = Number(revision.copy_id);

        cy.siteState('checkin', copy);
        cy.loginToAdmin();
        cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copy}`);
        cy.chooseOption('#jform_transition', site.transitions['Discard revision [test]']);
        cy.submitTask('article.save');
        cy.get('#system-message-container').should('contain.text', 'its draft was trashed or deleted');

        cy.siteState('revision', site.articles.author2).should('eq', null);
        cy.siteState('article', copy).its('state').then((state) => expect(Number(state)).to.eq(-2));
        cy.siteState('article', site.articles.author2).its('state').then((state) => expect(Number(state)).to.eq(1));
      });
    });
  });

  describe('a start transition with a category (Workflow - Category)', () => {
    // Only where Workflow - Category is installed and enabled on the development site.
    it('moves the draft there, but the original stays in its own category', function () {
      const start = site.transitions['Start revision [test]'];

      cy.siteState('transitioncategory', `${start},${site.categories.Draft}`).then((result) => {
        if (!result.categoryPlugin) {
          cy.siteState('transitioncategory', `${start},0`);
          this.skip();
        }
      });

      cy.siteState('article', site.articles.author2).its('catid').then((before) => {
        cy.loginToSite('author2');
        cy.visit(articleUrl(site.articles.author2));
        cy.get('.plg-workflow-revision-start button').click();
        cy.get('#jform_title').should('exist');

        cy.siteState('article', site.articles.author2).then((original) => {
          expect(Number(original.catid)).to.eq(Number(before));
          expect(Number(original.state)).to.eq(1);
        });

        cy.siteState('revision', site.articles.author2).then((revision) => {
          const copy = Number(revision.copy_id);

          cy.siteState('article', copy).its('catid').then((catid) => expect(Number(catid)).to.eq(site.categories.Draft));

          // End it again, for the tests below.
          cy.siteState('checkin', copy);
          cy.loginToAdmin();
          cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copy}`);
          cy.chooseOption('#jform_transition', site.transitions['Discard revision [test]']);
          cy.submitTask('article.save');
          cy.siteState('revision', site.articles.author2).should('eq', null);
        });
      });
    });

    after(() => {
      cy.siteState('transitioncategory', `${site.transitions['Start revision [test]']},0`);
    });
  });

  describe('revising the articles of others', () => {
    it('is refused for an article the reviser may not see', () => {
      cy.siteState('params', JSON.stringify({ revise_others_groups: ['3'] }));
      cy.siteState('access', `${site.articles.author2},6`);

      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-start input[name="id"]').invoke('val', String(site.articles.author2));
      cy.get('.plg-workflow-revision-start button').click();
      cy.get('#system-message-container').should('contain.text', 'You may not start a revision');
      cy.siteState('revision', site.articles.author2).should('eq', null);

      cy.siteState('access', `${site.articles.author2},1`);
      cy.siteState('params', JSON.stringify({ revise_others_groups: [] }));
    });

    it('with Author in "May Revise Items of Others", an author revises an article of another author', () => {
      cy.siteState('params', JSON.stringify({ revise_others_groups: ['3'] }));

      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.author2));
      cy.get('.plg-workflow-revision-start button').should('contain.text', 'Revise').click();
      cy.get('#jform_title').should('exist');

      cy.siteState('revision', site.articles.author2).then((revision) => {
        const copy = Number(revision.copy_id);

        expect(Number(revision.created_by)).to.eq(site.users.author);
        cy.siteState('article', copy).its('created_by').then((by) => expect(Number(by)).to.eq(site.users.author));

        // The reviser edits the draft as their own and submits it.
        cy.visit(`/index.php?option=com_content&task=article.edit&a_id=${copy}`);
        cy.get('#jform_title').clear().type('Revised by another author [test]');
        cy.chooseOption('#jform_transition', site.transitions['Submit revision [test]']);
        cy.window().then((win) => {
          win.Joomla.submitbutton('article.save');
        });
        cy.get('#system-message-container', { timeout: 20000 }).should('contain.text', 'Article saved');

        // An editor approves: the content is copied back, the original author stays.
        cy.loginToAdmin();
        cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${copy}`);
        cy.chooseOption('#jform_transition', site.transitions['Approve revision [test]']);
        cy.submitTask('article.save');
        cy.get('#system-message-container').should('contain.text', 'The revision was copied to item');

        cy.siteState('revision', site.articles.author2).should('eq', null);
        cy.siteState('article', site.articles.author2).then((original) => {
          expect(original.title).to.eq('Revised by another author [test]');
          expect(Number(original.created_by)).to.eq(site.users.author2);
          expect(Number(original.state)).to.eq(1);
        });
      });
    });

    after(() => {
      cy.siteState('params', JSON.stringify({ revise_others_groups: [] }));
    });
  });

  describe('Revise Only in Language', () => {
    const startInAdmin = () => {
      cy.loginToAdmin();
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.main}`);
      cy.chooseOption('#jform_transition', site.transitions['Start revision [test]']);
      cy.submitTask('article.save');
    };

    it('a translation is not revised: no Revise button, and the transition is refused, also for a Super User', () => {
      cy.siteState('params', JSON.stringify({ revise_language: 'en-GB' }));
      cy.siteState('language', `${site.articles.main},nl-NL`);

      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.page-header').should('contain.text', 'Revised article [test]');
      cy.get('.plg-workflow-revision').should('not.exist');
      cy.visit(myArticlesUrl);
      cy.get(`.plg-workflow-revision-articles tr[data-id="${site.articles.main}"]`).should('contain.text', 'Not in the language that is revised');

      startInAdmin();
      cy.get('#system-message-container').should('contain.text', `Item ${site.articles.main} is not in en-GB`);
      cy.siteState('revision', site.articles.main).should('eq', null);
      cy.siteState('checkin', site.articles.main);

      // Setting the language to en-GB in the same save does not let the transition through.
      cy.loginToAdmin();
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.main}`);
      // Without multilingual mode the field is a hidden input.
      cy.get('#jform_language').invoke('val', 'en-GB');
      cy.chooseOption('#jform_transition', site.transitions['Start revision [test]']);
      cy.submitTask('article.save');
      cy.get('#system-message-container').should('contain.text', `Item ${site.articles.main} is not in en-GB`);
      cy.siteState('revision', site.articles.main).should('eq', null);
      cy.siteState('article', site.articles.main).its('language').should('eq', 'en-GB');
      cy.siteState('checkin', site.articles.main);

      // The source language itself, and an item for all languages, may be revised.
      for (const language of ['en-GB', '*']) {
        cy.siteState('language', `${site.articles.main},${language}`);
        cy.loginToSite('author');
        cy.visit(articleUrl(site.articles.main));
        cy.get('.plg-workflow-revision-start button').should('contain.text', 'Revise');
      }
    });

    it('takes the source language of Translator Feedback, where it is enabled', () => {
      cy.siteState('params', JSON.stringify({ revise_language: 'translations' }));
      cy.siteState('translations', 'de-DE');
      cy.siteState('language', `${site.articles.main},en-GB`);

      cy.loginToSite('author');
      cy.visit(articleUrl(site.articles.main));
      cy.get('.page-header').should('contain.text', 'Revised article [test]');
      cy.get('.plg-workflow-revision').should('not.exist');

      cy.siteState('language', `${site.articles.main},de-DE`);
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-start button').should('contain.text', 'Revise');

      // Without Translator Feedback: any language.
      cy.siteState('translations', '');
      cy.siteState('language', `${site.articles.main},en-GB`);
      cy.visit(articleUrl(site.articles.main));
      cy.get('.plg-workflow-revision-start button').should('contain.text', 'Revise');
    });

    after(() => {
      cy.siteState('translations', '');
      cy.siteState('language', `${site.articles.main},*`);
      cy.siteState('params', JSON.stringify({ revise_language: '' }));
    });
  });

  describe('an excluded workflow', () => {
    it('does nothing: the revision transition of the Basic Workflow makes no draft', () => {
      cy.loginToAdmin();
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.other}`);
      cy.chooseOption('#jform_transition', site.transitions['Start revision [basic]']);
      cy.submitTask('article.save');
      cy.get('#system-message-container').should('contain.text', 'Article saved');
      cy.get('#system-message-container').should('not.contain.text', 'A revision of item');
      cy.siteState('revision', site.articles.other).should('eq', null);

      // No Revise button in the Basic Workflow either.
      cy.loginToSite('author');
      cy.visit(`/index.php?option=com_content&view=article&id=${site.articles.other}&catid=${site.categories.Other}`);
      cy.get('.page-header').should('contain.text', 'Other article [test]');
      cy.get('.plg-workflow-revision').should('not.exist');
    });

    it('works there once the workflow is no longer excluded', () => {
      cy.siteState('params', JSON.stringify({ workflows_excluded: [] }));
      cy.loginToAdmin();
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${site.articles.other}`);
      cy.chooseOption('#jform_transition', site.transitions['Start revision [basic]']);
      cy.submitTask('article.save');
      cy.get('#system-message-container').should('contain.text', 'A revision of item');
      cy.siteState('revision', site.articles.other).should('not.eq', null);
      cy.siteState('params', JSON.stringify({ workflows_excluded: ['1'] }));
    });
  });

  // Last: it starts a revision of the conflict article, which is done with by now.
  describe('Revise Any Article on My articles', () => {
    const search = (text) => {
      cy.get('#plg-workflow-revision-q').clear().type(text);
      cy.get('.plg-workflow-revision-search button[type="submit"]').click();
    };

    it('is not offered to an author who may only revise their own articles', () => {
      cy.loginToSite('author2');
      cy.visit(myArticlesUrl);
      cy.get('.plg-workflow-revision-myarticles h1').should('contain.text', 'My Articles');
      cy.get('.plg-workflow-revision-search').should('not.exist');
    });

    it('finds any published article of the workflow for an author in "May Revise Items of Others"', () => {
      cy.siteState('params', JSON.stringify({ revise_others_groups: ['3'] }));
      cy.loginToSite('author2');
      cy.visit(myArticlesUrl);
      // All test articles have it in their title (an earlier test renamed the one of author2).
      search('[test]');

      cy.get('.plg-workflow-revision-found').within(() => {
        cy.get(`tr[data-id="${site.articles.conflict}"] button[type="submit"]`).should('contain.text', 'Revise');
        cy.get(`tr[data-id="${site.articles.author2}"]`).should('exist');
        // Its title matches, but it is not in a workflow of the plugin.
        cy.get(`tr[data-id="${site.articles.other}"]`).should('not.exist');
      });

      // Not case-sensitive.
      search('CONFLICT ARTICLE');
      cy.get(`.plg-workflow-revision-found tr[data-id="${site.articles.conflict}"]`).should('exist');

      // A wildcard is a character like any other.
      search('%');
      cy.get('.plg-workflow-revision-found').should('not.exist');
      cy.get('.plg-workflow-revision-found-none').should('contain.text', '%');
    });

    it('does not find an article before its Start Publishing, nor start its revision by posting', () => {
      cy.siteState('publishup', `${site.articles.conflict},7`);
      cy.loginToSite('author2');
      cy.visit(myArticlesUrl);
      search('Conflict');
      cy.get('.plg-workflow-revision-found-none').should('exist');

      // A forged start with the ID of the scheduled article, from the Revise button of their own.
      cy.visit(articleUrl(site.articles.author2));
      cy.get('.plg-workflow-revision-start input[name="id"]').invoke('val', String(site.articles.conflict));
      cy.get('.plg-workflow-revision-start button').click();
      cy.get('#system-message-container').should('contain.text', 'You may not start a revision');
      cy.siteState('revision', site.articles.conflict).should('eq', null);

      cy.siteState('publishup', `${site.articles.conflict},-1`);
    });

    it('starts the revision from the search, as the reviser', () => {
      cy.loginToSite('author2');
      cy.visit(myArticlesUrl);
      search('Conflict');
      cy.get(`.plg-workflow-revision-found tr[data-id="${site.articles.conflict}"] button[type="submit"]`).click();
      cy.get('#jform_title').should('exist');

      cy.siteState('revision', site.articles.conflict).then((revision) => {
        expect(Number(revision.created_by)).to.eq(site.users.author2);
      });

      // Now the search offers to continue it.
      cy.visit(myArticlesUrl);
      search('Conflict');
      cy.get(`.plg-workflow-revision-found tr[data-id="${site.articles.conflict}"] a`).should('contain.text', 'Continue');
    });

    after(() => {
      cy.siteState('params', JSON.stringify({ revise_others_groups: [] }));
    });
  });
});
