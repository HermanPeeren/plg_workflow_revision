# How an author starts a revision

An author whose article is published can usually no longer edit it (the published
category denies them `core.edit.own`, or the workflow stage has no transition for them in
the backend). The revision starts with a transition on the *published* article, so the
author needs a way to pick the article and run that transition, on the site.

Two prototypes are built; both end in the same place: the draft in the site's edit form.

## Who may

The same rule for both, in `Policy/RevisePolicy` (plain PHP, unit-tested) and
`Service/StartOptions`:

1. logged in;
2. the author of the article (`created_by`), or in a group of **May Revise Items of
   Others**; when **May Revise Their Own Items** has groups, the author must be in one;
   Super Users always;
3. the article is in a workflow the plugin works in, in a stage with a published
   transition whose Revision action is *draft*, that the user may execute
   (`core.execute.transition` on that transition);
4. the article is not in revision by someone else. When it is in revision by the user,
   they get a link to continue instead.

The button only shows what the user may do; the request that starts the revision checks
all of it again on the server (POST, form token, rules 1–4), and then runs the transition
through Joomla's `Workflow::executeTransition()`, which checks the transition permission
once more and fires the plugin events as in the backend.

## A. A "Revise" button on the article

`overrides/html/com_content/article/default.php`, copied to
`templates/<template>/html/com_content/article/default.php`, shows above the article:

- **Revise**: a small POST form to
  `index.php?option=com_ajax&group=workflow&plugin=revision&format=html&task=start` with
  the article ID, the return URL and the form token. It starts the revision and redirects
  to `index.php?option=com_content&task=article.edit&a_id=<draft>`;
- **Continue your revision**: a link to that edit form, when the user's revision exists;
- nothing in all other cases (guests, other authors, articles outside the workflows).

### Why an override, and not a content event

The natural place would be `onContentAfterTitle` / `onContentBeforeDisplay`, but the
article view only imports the *content* plugins
(`components/com_content/src/View/Article/HtmlView.php`: `importPlugin('content')`).
Workflow plugins are imported only by the workflow code itself (`Workflow`,
`WorkflowBehaviorTrait`, versioning) and the backend articles list, so on the article page
this plugin is not loaded and its subscribers are never called. Core's own Edit icon is
not a way either: `layouts/joomla/content/icons` is only rendered for a user who may edit
the article, which is exactly what the author may not.

The override is three lines plus core's layout: it imports this plugin, dispatches the
plugin's own event `onWorkflowRevisionButton` with the article, prints the HTML the
plugin returns, and then `require`s core's article layout. A template that already has an
article override gets the first block at its top.

Alternatives considered:

- a tiny **content plugin** in the same package that forwards `onContentAfterTitle` to this
  plugin: no override, but a second extension to install and enable;
- a **system plugin** event (`onBeforeRender`) injecting the button into the document:
  fragile (where in the HTML?) and runs on every page.

## B. "My articles"

`index.php?option=com_ajax&group=workflow&plugin=revision&format=html&task=list`, linked
from a menu item (*System Links → URL*), shows in the site template:

- **Revisions in Progress**: the user's drafts, with a link to edit each;
- **Published Articles**: the articles the user wrote that are published and in a
  workflow (at most 100, most recently changed first), each with *Revise*, *Continue your
  revision*, or why not (*Being revised by somebody else*, *Cannot be revised*).

Editors in *May Revise Items of Others* see only their own articles here; they start a
revision of someone else's article with the button on the article, or in the backend.

It is rendered by the plugin with `tmpl/myarticles.php`, so a template can override it in
`templates/<template>/html/plg_workflow_revision/myarticles.php`.

Alternatives considered:

- an **override of the category list or the user's profile** with the same buttons: no
  new URL, but per template and only one category at a time;
- a **menu item type** of the plugin: plugins cannot add menu item types; that needs a
  component.

## Findings

- Both work on the development site with a jailed author; Cypress checks the button, the
  continue link, My articles, a refused forged POST of another author, a POST without the
  token, and the whole cycle (`tests/cypress/e2e/revision.cy.js`).
- After the redirect the author is in the normal frontend edit form; the stage's
  transitions (Submit revision) are in its transition field, so no more custom UI is
  needed for the rest of the cycle.
- com_ajax with `format=html` renders the result in the site template, with the page title
  set by the plugin; that is enough for a list page without a component.

## Recommendation

Use **both**: the button where the author reads the article, and My articles as the
author's overview (it is also the only place that lists the drafts in progress, which
are unpublished and so not on the site). If installing an override is a problem on a
site, add the forwarding content plugin (alternative of A) to the package.
