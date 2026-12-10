# Changelog

## 1.3.2 (2026-12-10)

- Fix: when the transition that starts a revision has a category of Workflow - Category,
  that plugin moved the published original into it (on guide.joomla.org: the original
  went to Revision Draft and stayed there after approval). The original now keeps its
  category, as it keeps its state and featured: a move is put back, with a warning to
  leave the category out of that transition. An original moved before this fix is put
  back in its category by hand (Content > Articles, or an UPDATE of `#__content`); its
  versions from the revision then still show the Revision Draft category.
- Fix: the versions of a draft that approval moves to the original kept an empty tag list
  (and any other empty object) as `[]` instead of `{}`. Joomla's version history then
  failed on them with "str_starts_with(): Argument #1 ($haystack) must be of type string,
  array given" when previewing or comparing such a version. To repair versions moved
  before this fix, per revised article (its id, and the ids of the versions that came
  from its draft; the versions with `"tags":[]` in their data):

  ```sql
  UPDATE `#__history`
     SET `version_data` = REPLACE(`version_data`, '"tags":[]', '"tags":{}')
   WHERE `item_id` = 'com_content.article.<id>'
     AND `version_data` LIKE '%"tags":[]%';
  ```

## 1.3.1 (2026-12-06)

- The Revise link is where core's Edit link was: at the right of the article, with the
  edit icon before its label, instead of a button on a line of its own.

## 1.3.0 (2026-12-06)

- **A package**, `pkg_workflow_revision`, with Workflow - Revision and a new plugin
  **Content - Revision**. A site with Workflow - Revision on its own gets the package as
  its update; Content - Revision is then enabled with it.
- **The Revise button without a template override**: Content - Revision shows it below
  the title of an article. The article override of 1.2 is no longer needed.
- **Replace the Edit Link** (on by default): no Edit link on the site for published
  articles in the workflows of the plugin, in the article, category and featured views,
  for everybody; they are changed through a revision. Drafts and articles not yet
  published keep it.
- **Revise Any Article** on My articles, for users in May Revise Items of Others and
  Super Users: a search by title through all published articles they may revise.
- Revising an article of someone else, and the search, respect Start and Finish
  Publishing, as core does: who may neither edit nor publish articles cannot revise a
  scheduled or expired one (security review).
- The package has its own update server, `updates-package.xml`; `updates.xml` brings
  sites with the plugin on its own into the package once.
- README: how to let every author revise every article.

## 1.2.0 (2026-12-04)

- **Revise Only in Language**: only articles in one language may be revised, for a site
  where the other languages are translations of it. Either a language of the site, or the
  source language of Translator Feedback (`com_translations`) when that component is
  enabled. No Revise button on the other articles, and the revision transition is refused
  for them, for Super Users too. Articles for All languages may always be revised; a
  revision already running can be finished. Default: all languages, as before.

## 1.1.0 (2026-12-03)

- **Lock During Revision** (on by default, also for revisions already running when you
  update): an item in revision can only change through its revision. Saving it, other
  transitions, publishing, unpublishing, featuring and trashing it are refused, for Super
  Users too, until the revision is approved or its draft is trashed. The Batch actions of
  the articles list cannot be stopped. Changed During Revision only shows when the lock
  is off. With the lock on, an original left checked out no longer holds up approval.
- README: how May Revise Items of Others lets every author revise any article, or only
  their own.
- An end-to-end test of an author revising an article of another author.

## 1.0.1 (2026-12-02)

Fixes from a security review.

- Starting a revision of someone else's article needs the right to see it (its access
  level and its category's), besides May Revise Items of Others.
- A draft in review can no longer be changed by its reviser, even where the category lets
  authors edit their own articles; a transition back to draft makes it editable again.
- An ordinary publishing transition cannot publish a draft as an article of its own: only
  the approving transition ends a revision.
- Approval is refused while the original is open in an edit form.
- A failed start puts the original back in its stage, state and featured; a failed
  approval leaves the original's custom field values as they were and does not move the
  draft's history; the draft is unpublished again.
- Starting a revision no longer changes whether the original is featured.
- Copying images for a jailed reviser: only file types and sizes com_media allows; a
  symlink in a media folder is not followed out of it; an existing file or link at the
  target is never written through.
- The plugin's settings fields all have filters.

## 1.0.0 (2026-12-02)

First version as its own repository: a rewrite of the revision plugin of
`workflow-plugins`.

- Included / Excluded Workflows (shared with Workflow - Category): the plugin works only
  in the workflows you choose; a workflow in both lists is refused.
- The draft is a proper new item: its own asset, its own workflow association, a unique
  alias in the draft category, the original's tags and custom field values, not featured.
- The original stays published, featured and in its stage while it is in revision; a
  second revision of the same item is refused.
- Approval copies only the content back, through the component's model (a new version
  with a note, Smart Search, events); the original keeps its alias, category, state,
  featured, author, dates and access. The draft's tags and field values go back too.
- The draft's version history is moved to the original before the draft is deleted.
- A change of the original during the revision is detected: confirm, warn or refuse.
- Trashing or deleting the draft ends the revision.
- Who may revise: the author by default; user groups for own and for others' items.
- Starting a revision on the site: a Revise button (article override) and a My articles
  page, both through com_ajax with a token check.
- For a reviser jailed by Restricted FS: the images the draft uses are copied into their
  own folder and the draft refers to the copies (option, on by default).
- Queries with `createQuery()` and bound values; MySQL and PostgreSQL.
- Update server (updates.xml) and releases on GitHub.
