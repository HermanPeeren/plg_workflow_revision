# Security review

The plugin is checked against every point of the Security section of the Joomla
Programmers Manual (<https://manual.joomla.org/docs/next/security/>), including the two
chapters it refers to: server-side form validation and Input.

This review is a **release step**: before a version is tagged, go through the checklist at
the end. The rules that can be checked automatically are tested on every run in
`tests/Unit/SecurityTest.php` (part of `composer test`, so of CI).

Last full review: 1.3.2, 2026-12-10.

## What is input here

1. **The plugin's parameters** (extensions, workflows, categories, groups, conflict mode,
   media copying): filled in by a user who may manage plugins.
2. **The transition action** (Revision: draft / review / approved): filled in by a user
   who may edit workflows.
3. **Running a transition** on an item, in the backend or the frontend edit form or the
   articles list: Joomla checks that the user may execute it; the plugin decides what the
   revision step does.
4. **The plugin's own entry point**, `com_ajax` `plugin=revision group=workflow`:
   `task=start` with an article ID and a return URL, and `task=list`. This is the input
   that matters most: any visitor can send it.
5. **The content of the item** (text and images JSON): the paths in it decide which files
   are copied for a jailed reviser.

## Fundamentals

### No 1: all user input is evil

| Input | Filtered / validated | Where |
|---|---|---|
| Transition action | `filter="word"`, then only `draft`, `review`, `approved` mean something | `forms/action.xml`, `RevisionStep::resolve()` |
| Included / excluded workflows | `intarray` filter; normalised to positive integers; a workflow in both lists refused | `WorkflowFilter`, `WorkflowlistsRule` |
| Allowed / forbidden extensions | `cmd` filter | `revision.xml` |
| Groups, categories | `intarray` / `integer` filters; normalised again in the policies | `revision.xml`, `RevisePolicy` |
| Conflict mode | Unknown values become *confirm* | `ConflictPolicy` |
| Revise Only in Language | `filter="cmd"`; empty, `translations` or a language code, compared as a string; Translator Feedback's source language read only when that component is enabled; escaped in the message | `revision.xml`, `LanguagePolicy`, `Revision::languagePolicy()` |
| Lock During Revision | `filter="integer"`; read as a boolean, default on | `revision.xml`, `Revision::locks()` |
| `task=start`: method, token | POST only, `Session::checkToken('post')`, logged in | `Revision::startAndGetTarget()` |
| `task=start`: article ID | Integer; the article must exist, be in a supported, included workflow, in a stage with a *draft* transition the user may execute, and the user must pass RevisePolicy and LanguagePolicy; then Joomla's `Workflow::executeTransition()` checks the transition again | `StartOptions::forItem()`, `RevisePolicy`, `LanguagePolicy` |
| `task=start`: return URL | Base64, decoded and only used when `Uri::isInternal()` | `Revision::returnUrl()` |
| `task=list`: search `q` | Only read for a user in May Revise Items of Others or a Super User; `getString`, cut to 100 characters, lower-cased and compared with `LOWER(title)`; `%`, `_` and `\` escaped for LIKE and the value bound; shown escaped | `Revision::myArticles()`, `Revision::revisableArticles()`, `tmpl/myarticles.php` |
| Replace the Edit Link | `filter="integer"`; read as a boolean, default on | `revision.xml`, `Revision::onWorkflowRevisionPrepareItem()` |
| Paths in the item's content | Only relative paths under the local filesystem's folders, or URLs of the site itself; `..`, backslashes, NUL, other hosts and schemes ignored; on disk again checked with `realpath()` to stay below the site root; nothing is overwritten | `MediaPaths`, `LocalFileStore` |

### No 2: client-side security is no security

The Revise button is only shown to users who may start a revision, but the request it sends
is checked completely on the server. Cypress posts a start request for another author's
article (refused) and one without the token (refused).

### No 3: don't do your own crypto

There is no cryptography. The CSRF token is Joomla's.

### No 4: no security by obscurity

The protections are documented here and in the code.

### No 5: reduce the attack surface

Core is used wherever it exists: the workflow component and its transition permission and
events, `Workflow::executeTransition()` for the frontend start, the component's tables and
admin model for storing (assets, tags, versions, events), the Form system, the query
builder. The only own entry point is the com_ajax handler; the only own table is
`#__workflow_revisions`.

## Common vulnerabilities

### XSS

The layouts output language strings, integers and escaped values
(`htmlspecialchars` via `$e()` for titles and URLs). Messages are language strings with
`Text::sprintf()` of integers or escaped titles. `SecurityTest::testMessagesAreLanguageStrings`
checks that no message is a raw variable. Rewritten attribute values in the draft's HTML
are escaped with `htmlspecialchars()`. Workflow titles in the form rule's message are
escaped too: core's workflow form has no filter on the title.

### SQL injection

All queries use `createQuery()` with bound parameters (`bind()`, `whereIn()`) and quoted
names. `SecurityTest::testQueriesBindTheirValues` checks for `quote()` of variables and
values concatenated into queries.

### File system

Files are only copied (never moved, deleted or overwritten), only for a user Restricted FS
jails, only from below the site root into that user's own folder, and only files the item
already refers to, and only of the file types and sizes com_media allows for uploads
(its *Legal Extensions* and *Maximum Size*). `LocalFileStore` refuses absolute paths,
`..`, a source whose real path is not below the media folder it is named in (a symlink
out of it), a target that exists or is a link (also a dangling one), and symlinked folders
that lead outside the site; it checks where the existing part of a target folder really is
before it creates the rest. See `LocalFileStoreTest` (the symlink cases run on CI).

### Unrestricted file uploads

None.

### CSRF

`task=start` changes data: POST with the form token. `task=list` only reads. Everything
else goes through Joomla's own forms.

### Direct file access

Every PHP file starts with `defined('_JEXEC') or die;` (checked by `SecurityTest`).

### Dangerous functions

No `eval`, `exec`, `unserialize` etc. (checked by `SecurityTest`).

### Access control

- Changing the plugin or a transition needs the rights to manage plugins / workflows.
- Starting a revision needs the transition permission and RevisePolicy (author, or groups);
  Joomla checks the transition again when it runs it. A reviser of others' items must
  also be allowed to see the item: its access level and its category's (Super Users
  excepted), and, unless they may edit or publish it, its publishing dates.
- Editing the draft needs the normal edit rights in the Revision Draft category; the
  draft gets its own asset, so the original's permissions are not copied to it. Once in
  review, the reviser cannot save it (`onContentBeforeSave`), whatever the category's
  rights; Super Users can.
- A transition that publishes is refused for a draft: only the approving transition ends
  a revision, so a draft never becomes a published article of its own.
- Approving needs the permission of the *approved* transition. The copy-back saves through
  the admin model in that request; it does not check `core.edit` on the original again:
  the permission to approve is the permission to change the original. Approval is
  refused while the original is checked out by another user. The approver may be the
  reviser: see the known limits.
- My articles lists the logged-in user's own articles and drafts. Its search for any
  article is only there for users in May Revise Items of Others and Super Users, and only
  finds published articles in published categories whose access level and category
  access level are the user's, within their publishing dates (unless the user may edit or
  publish articles, as in core), in the workflows of the plugin and the language that is
  revised; whether each may be revised is then decided as for the Revise button, and
  starting one is checked again by `task=start`, which checks the dates too.
- Replace the Edit Link only hides a link (the article's `access-edit` for the page being
  shown); it grants nothing and takes no right away. Content - Revision only forwards
  events and does nothing when Workflow - Revision is disabled.
- Revise Only in Language is checked when the revision transition runs (backend,
  frontend, API), for every user, and also decides the Revise button. It is a rule for the
  editorial work, not access control: whoever may edit a translation still can. It uses
  the language stored before a save, so changing the language in the same save as the
  revision transition does not get round it.
- **The lock** (Lock During Revision, on by default): an original in revision can only
  change through its revision, for every user and also without one (CLI). Refused: saving
  it (backend, frontend, API, restoring a version: `onContentBeforeSave`), any transition
  other than its revision, also in a workflow the plugin no longer works in
  (`onWorkflowBeforeTransition`), publishing, unpublishing, trashing (and so deleting,
  which needs a trashed item) and featuring it (`onContentBeforeChangeState`,
  `onContentBeforeChangeFeatured`). Not locked: the Batch actions (access, language,
  category, tags, workflow stage): a batch request only imports content plugins, its
  event cannot stop the batch, and the table's store sets a new modified date anyway, so
  approval treats it as a change (Changed During Revision); approval keeps the original's
  access, language and category. Ordering, check-in and hits change no content.
  The plugin's own changes (start, approval) pass through a flag that is always reset
  (`finally`). The messages contain only integers.

## Known limits

- Copied images are not removed when a revision is discarded.
- See also [development.md](development.md#known-limits).

## Reviews

- 1.0.1 (2026-12-02): an independent code review and a walk through the manual's Security
  section. No high or medium findings. Fixed: the view access check for revising others'
  items; the reviser changing a draft in review; a publishing transition on a draft;
  approval of a checked-out original; restoring stage, state and featured after a failed
  start, and the field values after a failed approval; the featured flag on start;
  file types, sizes, symlinks and existing targets when copying images; filters on the
  settings fields. Documented: self-approval, copied images after approval, the existence
  of media files.

- 1.1.0 (2026-12-03): the lock. An independent code review against Joomla 6.2.2's
  models and a walk through the manual's Security section. No high findings. Fixed:
  the lock in a
  workflow that was excluded later; the lock for a save without a user; the bypass flag
  reset after a failed start; approval no longer held up by a checked-out original when
  the lock is on. Documented: the Batch actions are not locked; the
  stored conflict mode still applies with the lock on; the lock applies at once to
  running revisions after the update.

- 1.2.0 (2026-12-03): Revise Only in Language. An independent code review against
  Joomla 6.2.2 (every way a transition runs, ComponentHelper, the content language field)
  and a walk through the manual's Security section. No high or medium findings. Fixed: the
  language is taken from before the save, so changing it with the transition does not
  pass; clearer messages; a CLI guard on the Cypress state tool. Documented: the
  transition is still offered in the administrator; a deleted content language.

- 1.3.0 (2026-12-06): the package, Content - Revision, Replace the Edit Link and the
  search on My articles. An independent code review against Joomla 6.2.2 (the article,
  category and featured views, PackageAdapter, the Updater, PluginHelper) and a walk
  through the manual's Security section. No high findings. Fixed: the search, and the
  check when a revision of someone else's article starts, now respect Start and Finish
  Publishing, as core does for users who may not edit or publish (medium: a scheduled
  article could be found and copied before its date); the package has its own update
  file, so no site is offered a release twice; the search is case-insensitive on
  PostgreSQL too; it says when not all matches are shown. Documented: extra queries per
  article on category pages for users who may edit.

- 1.3.1 (2026-12-06): only the markup of the Revise / Continue link changed
  (`tmpl/button.php`). Checked: every output is still escaped, a language string or an
  integer; starting a revision is still a POST with the form token, checked on the
  server as before. No findings.

- 1.3.2 (2026-12-10): `HistoryData::rewrite()` decodes a version's JSON into objects
  instead of arrays, so empty objects stay `{}`. Checked: the same columns are replaced,
  the same values written with a bound query; input that is not a JSON object is still
  left as it is. Starting a revision also remembers the original's category and puts it
  back after the transition (`RevisionService::restoreCategory()`: an UPDATE with bound
  integers, of the original only, only for a transition this plugin already allowed in
  `checkStart()`). No new input; the Cypress helper `transitioncategory` is test-only. No
  findings.

## Release checklist

- [ ] `composer test` passes, including `SecurityTest`.
- [ ] `composer analyse` passes.
- [ ] The Cypress specs pass on the development site.
- [ ] New form fields have a filter, and the values are validated where they are used.
- [ ] New queries use `bind()` / `whereIn()`.
- [ ] New output is a language string or escaped.
- [ ] Any new entry point checks method, token, login and RevisePolicy on the server.
- [ ] Any new file operation stays below the site root and never overwrites.
- [ ] Dependencies: `composer audit` reports nothing.
- [ ] Walk through the manual's Security section once more for anything new.
- [ ] Set "Last full review" above to the version and date.
