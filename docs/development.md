# Developing the Workflow - Revision plugin

## Layout

`src/` is the root of the installable package `pkg_workflow_revision`, laid out as it will
be on a site. The package lists its plugins as folders, not zips, so `build/build.php`
zips `src/` as it is:

```
src/
  pkg_workflow_revision.xml             the package manifest; the update server; <files folder="plugins">
  script.php                            package script: enables Content - Revision when it comes new to a
                                        site where Workflow - Revision is already enabled
  language/en-GB/                       pkg_workflow_revision.sys.ini
  plugins/content/revision/             Content - Revision: forwards the article views' events
    revision.xml                        its manifest
    services/provider.php               gets the application's dispatcher
    src/Extension/Revision.php          onContentPrepare → onWorkflowRevisionPrepareItem,
                                        onContentAfterTitle → onWorkflowRevisionButton
  plugins/workflow/revision/
    revision.xml                        the plugin's manifest (its <files> relative to this folder)
    script.php                          install script: Joomla 6.1 / PHP 8.3 checks; leaves the plugin disabled
    services/provider.php               the composition root: builds the plugin and its services lazily
    forms/action.xml                    the transition action: Revision (draft / review / approved)
    language/en-GB/                     plg_workflow_revision(.sys).ini
    sql/                                #__workflow_revisions (install, uninstall, updates), MySQL and PostgreSQL
    tmpl/button.php                     the Revise / Continue button above an article
    tmpl/myarticles.php                 the My articles page, with the search for any article
    src/
      Extension/Revision.php            the plugin: the events and the com_ajax entry point
      Service/RevisionService.php       start, move, approve: the work on tables, history, fields, tags
      Service/RevisionStore.php         the #__workflow_revisions records
      Service/StartOptions.php          may this user start a revision of this item, with which transition
      Policy/                           the decisions, plain PHP, unit-tested:
        RevisionStep.php                  what a transition does to an item (start, to draft/review, approve)
        RevisePolicy.php, StartDecision.php who may start a revision
        LanguagePolicy.php                in which language (Revise Only in Language)
        CopyPolicy.php                    which columns the draft gets and which go back
        AliasPolicy.php                   the draft's unique alias
        ConflictPolicy.php, ConflictDecision.php the original changed during the revision
        HistoryData.php                   rewriting a moved version
        RevisionRecord.php                one revision
      Media/                            images for a reviser jailed by Restricted FS, plain PHP except LocalFileStore:
        RestrictedFsJail.php              who Restricted FS jails, and where
        MediaPaths.php                    finding and rewriting references in the images JSON and HTML
        ImageCopier.php, FileStore.php    planning and making the copies
        LocalFileStore.php                the site's files, never outside the site root
        DraftMedia.php                    the two together, for the draft's columns
      Workflow/WorkflowFilter(Trait).php included / excluded workflows (shared with Workflow - Category)
      Field/WorkflowsField.php          list of all workflows (type="Workflows")
      Rule/WorkflowlistsRule.php        no workflow both included and excluded
tests/
  Unit/                                 PHPUnit, no Joomla, no database
  Support/                              Package.php (the package's parts, from the manifests), MemoryFileStore.php
  cypress/                              specs against the development site; tools/state.php reads the database
build/build.php                         zips src/ into build/pkg_workflow_revision-<version>.zip
tools/                                  install-local.php, setup-test-site.php, add-update.php, phpstan-bootstrap.php
```

The namespaces are `Yepr\Plugin\Workflow\Revision` and `Yepr\Plugin\Content\Revision`. Form field and rule type names are one
capitalised word (`Workflows`, `Workflowlists`).

## The events

| Event | What the plugin does |
|---|---|
| `onContentPrepareForm` | transition form: adds the Revision action (only in a workflow the plugin works in); item form: a notice on an original in revision and on a draft |
| `onWorkflowBeforeTransition` | refuses a revision of an item already in revision, by a user who may not (RevisePolicy), or of an item in another language (LanguagePolicy); refuses any other transition on an original in revision (the lock); on approval applies the ConflictPolicy |
| `onContentBeforeChangeState`, `onContentBeforeChangeFeatured` | the lock: refuse publishing, unpublishing, trashing, featuring an original in revision |
| `onContentBeforeSave` | the lock: refuses saving an original in revision (not the plugin's own save on approval); refuses a reviser's change of a draft in review |
| `onWorkflowAfterTransition` (priority MIN, after the publishing plugin) | start: makes the draft and puts the original back in its stage and state; draft/review: moves the draft to its category; approved: copies back |
| `onContentChangeState` (trash), `onContentAfterDelete` | a trashed or deleted draft ends the revision |
| `onWorkflowRevisionButton` | the plugin's own event, dispatched by Content - Revision on `onContentAfterTitle` of an article page (or by an article override of 1.2): the button's HTML, once per article |
| `onWorkflowRevisionPrepareItem` | the plugin's own event, dispatched by Content - Revision on `onContentPrepare` of the article, category and featured views: switches off `access-edit` of a published article in a workflow of the plugin (Replace the Edit Link), so the views show no Edit link |
| `onAjaxRevision` | `task=start` (POST, token): start and redirect to the draft's edit form; `task=list`: My articles |

The transition handlers skip unless `isSupported($context) && isTransitionIncluded($transition)`.

### How the revision mechanism works

- **Start.** The draft is a new row built by `CopyPolicy::draft()` (ID 0, asset 0, the
  reviser as author, unpublished, not featured, hits 0) with a unique alias in the
  Revision Draft category, stored through the component's table: the table makes its own
  asset; the Taggable behaviour copies the tags (`newTags`). Its workflow association is
  created in the stage of the transition; the original is put back in its own stage, and
  its state is restored if the publishing plugin changed it. The custom field values are
  copied row by row. A record (`#__workflow_revisions`) holds original, copy, reviser, the
  original's stage and its `modified`.
- **Approve.** (1) The draft's versions are moved to the original: `item_id` changed, and
  `version_data` rewritten with the original's ID, category, alias and author
  (`HistoryData`), none current. This must come before the delete: deleting a row deletes
  its history (Versionable behaviour). (2) The draft's field values replace the
  original's. (3) The original is saved through the component's admin model with only the
  content columns (`CopyPolicy::copyBack()`), the draft's tags and a version note: a new
  current version, Smart Search, cache, the save events. (4) The draft is deleted
  (fields, association, table row with its asset and tags) and the record removed.
- **Tags.** Storing a taggable table without `newTags` removes its tags, so moving the
  draft to another category sets them first.
- All queries use `createQuery()` and bound values.

## The development site

`/joomla` holds Joomla 6.2.2, installed and git-ignored:

- URL: http://localhost/plg_workflow_revision/joomla (WAMP's Apache);
- database `jlatest-workflow-revision` (user `root`, no password), table prefix `jwr_`;
- a Super User for the specs (see `cypress.env.json`, git-ignored);
- Restricted FS 1.4.0, installed from a zip of a local copy of `plugins/system/restrictedfs`.

To set it up again from scratch (check the latest stable release first with
`gh release view --repo joomla/joomla-cms --json tagName --jq .tagName`):

```bash
curl -sSL -o joomla.tar.gz https://github.com/joomla/joomla-cms/releases/download/6.2.2/Joomla_6.2.2-Stable-Full_Package.tar.gz
mkdir -p joomla && tar -xzf joomla.tar.gz -C joomla && rm joomla.tar.gz
mysql -uroot -e 'CREATE DATABASE `jlatest-workflow-revision`'
php joomla/installation/joomla.php install -n --site-name="Workflow Revision dev" --admin-user=Admin --admin-username=<user> --admin-password=<password> --admin-email=admin@example.invalid --db-type=mysqli --db-host=localhost --db-user=root --db-pass= --db-name=jlatest-workflow-revision --db-prefix=jwr_
rm -rf joomla/installation
mysql -uroot jlatest-workflow-revision -e "UPDATE jwr_guidedtours SET autostart = 0"
# Restricted FS: zip a copy of its plugin folder (manifest restrictedfs.xml, license.txt, services, src) and
php joomla/cli/joomla.php extension:install --path=<restrictedfs.zip>
composer install-local
cp cypress.env.json.dist cypress.env.json   # and fill it in
php tools/setup-test-site.php
```

`tools/setup-test-site.php` (idempotent; the Cypress specs run it first) switches
workflows and versions on for articles and creates:

- a workflow "Revision [test]" with the stages Draft, Published, Revision Draft and
  Revision Review, and transitions Publish, Start revision (*draft*, Authors may execute),
  Submit revision (*review*, Authors), Back to draft (*draft*), Approve revision
  (*approved*) and Discard revision (trashes; from any stage), plus "Start revision
  [basic]" in the Basic Workflow, which the plugin excludes;
- categories Revision [test] → Manual, Revision Draft, Revision Review (Authors may not
  edit their own items in Manual and Review), and Other [test] in the Basic Workflow;
- users author, author2 (Authors) and publisher (Publishers), password `testPassword`
  from `cypress.env.json`;
- Restricted FS jailing the Authors group; the plugin's options; a tag and a custom field;
- fresh test articles (with images, a tag and a field value) and their history; the old
  ones, their revision records and the copied images are removed;
- Content - Revision enabled, and an article override of 1.2 in Cassiopeia removed.

It prints the IDs as JSON.

## Commands

| Command | What it does |
|---|---|
| `composer test` | PHPUnit (265 tests), including `PackageTest` and `SecurityTest` |
| `composer analyse` | PHPStan, level 8 with deprecation rules, against the Joomla in `/joomla` |
| `composer cs` | phpcs: PSR-12, with Joomla's tabs in `src/` |
| `composer cs-fix` | php-cs-fixer on tests, build and tools |
| `composer audit` | known vulnerabilities in the dependencies |
| `composer build` | the package zip in `build/` |
| `composer install-local` | build, then install into `/joomla` through Joomla's CLI |
| `npx cypress run` | the Cypress specs (33, about two minutes); copy `cypress.env.json.dist` to `cypress.env.json` first |

CI runs test, analyse, cs, audit and build on every push. Cypress needs the development
site, so it is run by hand.

## Releasing

1. Bump `<version>` in `src/pkg_workflow_revision.xml` and in the manifests of both
   plugins (`PackageTest` checks they are the same), add an empty schema update
   `sql/updates/*/<version>.sql` when the table does not change, and add the version to
   `CHANGELOG.md`. The release adds the package to `updates-package.xml` (the package's
   update server). `updates.xml`, the update server of the plugin on its own up to 1.2.0,
   gets one entry only, with the first package release: the plugin with the package zip,
   so those sites update into the package. Two files, because Joomla matches an entry to
   any installed extension of that type and element: one file with both would offer every
   release twice.
2. Go through the checklist in [security-review.md](security-review.md) and set its "Last
   full review" line to the new version.
3. Run the Cypress specs on the development site.
4. Commit, and push a tag `v<version>`.

## Known limits

- **Revise Only in Language.** The revision transition is still offered in the
  administrator for an article in another language; it is refused when it runs, and the
  other changes of that save are kept. When the chosen content language is deleted, the
  setting still applies, but the plugin form shows All languages and saving it clears it.
- **Fields per category.** Custom fields assigned to some categories only are copied to
  the draft, but not shown in its edit form when the Revision Draft category is not one of
  them; they are copied back unchanged.
- **Copied images stay** in the reviser's `revision-<id>` folder when a revision is
  discarded (see [images.md](images.md)).
- **A restored draft.** Restoring a trashed draft from the trash does not bring its
  revision back; it is then an ordinary unpublished article.
- **Save after approval.** Approving with *Save* (not *Save & Close*) in the draft's edit
  form ends on an item that no longer exists; Joomla shows an error. Use Save & Close, or
  run the transition from the list.
- **Restricted FS jails by direct groups only**: a user in a child group of a jailed group
  is not jailed, so no images are copied for them (and they don't need it).
- **Batch move.** Joomla 6.2 does not load workflow plugins in `batchMove()`: a batch move
  of a draft is not seen by the plugin (it stays a draft; its record still points to it).
- **The Edit link** goes only in com_content's article, category and featured views,
  which dispatch `onContentPrepare` with the article's own params. A module or another
  extension that shows an Edit link decides on its own. Taking the link away is not access
  control: who may edit a published article can still open its edit form by its URL, or
  in the administrator.
- **The Revise button** is on the article page only, not in category and featured lists.
- **Queries for the Edit link.** For a user who may edit, each published article on a
  category or featured page costs a query or two (is it in a workflow of the plugin?).
  For other users there are none.
- **The search** reads at most 100 matching articles, by title, and shows at most 25 that
  may be revised; it then says so.
- **Self-approval.** A user who may run both the start and the approving transition can
  approve their own revision. Give the approving transition to other groups than the
  revisers if a second pair of eyes is required.
- **Copied images after approval.** For a jailed reviser, the approved original refers to
  the copies in the reviser's own folder, so the reviser can later replace those files
  with the media manager. Move them to a shared folder after approval when that matters.
- **Which media files exist.** Whether an image the draft refers to was copied tells a
  jailed reviser that the file exists. This only concerns files in the site's media
  folders, of the types com_media allows.
- Only `com_content` has the frontend start (button, My articles); the transitions
  themselves work for any component with workflows and categories.
