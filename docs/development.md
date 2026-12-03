# Developing the Workflow - Revision plugin

## Layout

`src/` is the root of the installable package, laid out as it will be on a site:

```
src/
  revision.xml                          the manifest; <files folder="plugins/workflow/revision">
  script.php                            install script: Joomla 6.1 / PHP 8.3 checks; leaves the plugin disabled
  plugins/workflow/revision/
    services/provider.php               the composition root: builds the plugin and its services lazily
    forms/action.xml                    the transition action: Revision (draft / review / approved)
    language/en-GB/                     plg_workflow_revision(.sys).ini
    sql/                                #__workflow_revisions (install, uninstall, updates), MySQL and PostgreSQL
    tmpl/button.php                     the Revise / Continue button above an article
    tmpl/myarticles.php                 the My articles page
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
overrides/html/com_content/article/default.php   the article override with the Revise button (not in the package)
tests/
  Unit/                                 PHPUnit, no Joomla, no database
  Support/                              Package.php (the package's parts, from the manifest), MemoryFileStore.php
  cypress/                              specs against the development site; tools/state.php reads the database
build/build.php                         zips src/ into build/plg_workflow_revision-<version>.zip
tools/                                  install-local.php, setup-test-site.php, add-update.php, phpstan-bootstrap.php
```

The namespace is `Yepr\Plugin\Workflow\Revision`. Form field and rule type names are one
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
| `onWorkflowRevisionButton` | the plugin's own event, dispatched by the article override: the button's HTML |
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
- the article override in Cassiopeia.

It prints the IDs as JSON.

## Commands

| Command | What it does |
|---|---|
| `composer test` | PHPUnit (226 tests), including `PackageTest` and `SecurityTest` |
| `composer analyse` | PHPStan, level 8 with deprecation rules, against the Joomla in `/joomla` |
| `composer cs` | phpcs: PSR-12, with Joomla's tabs in `src/` |
| `composer cs-fix` | php-cs-fixer on tests, build and tools |
| `composer audit` | known vulnerabilities in the dependencies |
| `composer build` | the package zip in `build/` |
| `composer install-local` | build, then install into `/joomla` through Joomla's CLI |
| `npx cypress run` | the Cypress specs (18, about a minute); copy `cypress.env.json.dist` to `cypress.env.json` first |

CI runs test, analyse, cs, audit and build on every push. Cypress needs the development
site, so it is run by hand.

## Releasing

1. Bump `<version>` in `src/revision.xml` and add the version to `CHANGELOG.md`.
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
- **The Revise button needs the override** (or another way to dispatch
  `onWorkflowRevisionButton`); see [selecting-articles.md](selecting-articles.md).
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
