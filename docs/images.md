# Images in a revision, and Restricted FS

This document is for one decision: **where the images of a published article live**, once
authors are jailed in their own media folder by Restricted FS. It describes how Restricted
FS works (read from its code, version 1.4.0, and checked on the development site), what the
plugin does now, and the options.

## How Restricted FS restricts a user

Restricted FS (`plg_system_restrictedfs`, by Dimitris Grammatikogiannis) is a system plugin
and a media provider.

- **Only in the media manager.** In `onAfterRoute` it does nothing unless the request is
  `option=com_media` (the media manager, the media field's modal, the editor's image
  button and its uploads all are). There, for a jailed user, it removes the *local*
  filesystem plugin from `PluginHelper`'s list of loaded plugins (by reflection) and
  imports itself as the media provider. Everywhere else nothing is restricted: an article
  may refer to any image, the site shows it, and a save is not checked.
- **Who is jailed:** a user who is *directly* in one of the groups of the option
  `jail_usergroups` (`$user->groups`, compared with `array_intersect`). Parent groups do
  not count: with the installed default `"2"` (Registered), an Author (directly in group 3
  only) is **not** jailed. To jail authors, add their group itself.
- **The folder:** `<storage_path>/users/<name>`, with `storage_path` `images` by default;
  `<name>` is `md5(username)` when *mask usernames* is on, otherwise the username with
  `@ . \ / * ? < >` replaced (`.` by `-`, the others by `_`) and URL-encoded. The folder is
  made when the provider is first asked for its adapters.
- **The adapter** is called `restrictedfs-<name>`; paths look like
  `restrictedfs-author:/a.jpg`. `..` in a path is refused (Joomla's `Path::check()`).
- **TinyMCE:** in `onBeforeCompileHead` it points TinyMCE's drag-and-drop upload to the
  user's adapter.

Checked on the development site (`tests/cypress/e2e/restrictedfs.cy.js`, Authors jailed):

| Request (media API, on the site) | Jailed author | Publisher (not jailed) |
|---|---|---|
| `local-images:/` | 500 *Media Provider not found* | 200, the whole images folder |
| own `restrictedfs-<name>:/` | 200 | 200: the provider is registered for **everybody**, and the folder `images/users/publisher` is made |
| someone else's `restrictedfs-...` | 500 *The account was not found* | 500 |
| `restrictedfs-author:/../../headers/` | 400 *relative paths not permitted* | - |

What this means for a revision: a jailed author who opens the draft of an article whose
images are in `images/headers/` sees those images in the article, but the media field and
the editor's image dialog cannot show or select them: the field's value points to an
adapter (`local-images`) that does not exist for them. They can keep the image (by not
touching the field) or pick one from their own folder; they cannot pick another one of the
site's images.

## What the plugin does now

Option **Copy Media for Restricted Users** (on by default). When Restricted FS is enabled
and jails the user who starts the revision:

1. every local file the draft refers to (the images JSON: intro and full text image; the
   HTML: `src`, `srcset`, `href`, `poster`, `data` and the media manager's `data-path`)
   that is outside the user's folder is copied to
   `<their folder>/revision-<original id>/<path below the top folder>`; for
   `images/headers/a.jpg` that is `images/users/author/revision-12/headers/a.jpg`;
2. the draft refers to the copies, also in the `#joomlaImage://local-images/...` part of
   a media field value and in `data-path`;
3. a file that is already there with the same content is reused; a different file with
   the same name gets `-2`, `-3`, ...; nothing is ever overwritten; files on other sites,
   `data:` URIs and paths with `..` are left alone;
4. on approval the **paths are kept as they are in the draft**: the published article
   now refers to `images/users/author/revision-12/...`.

So the published article ends up with its images in the author's folder. That works (the
site shows them), but it is probably not where the images of a published article should
stay. That is the decision below.

Not done: copied files are not removed when a revision is discarded, and not when the
original's images are later replaced.

## Options for the final image folder

### A. Keep the user's path (what the plugin does now)

The published article refers to `images/users/<name>/revision-<id>/...`.

- + Nothing more to build; the author can keep editing those images in a next revision.
- − The site's images end up spread over user folders; the user's name (or its md5) is in
  the public URLs.
- − Deleting or blocking a user does not delete their folder, but a cleanup of user
  folders would break published articles.
- − A next revision by *another* author copies them again, into that author's folder.

### B. Move to a folder per article on approval

On approval, copy what is in the user's revision folder to e.g.
`images/articles/<article id>/...` and rewrite the paths (the same code, in the other
direction; the original's images are then outside every user folder again).

- + One place per article, independent of who wrote it; easy to find and clean up.
- + The next revision copies from there into the reviser's folder, as now.
- − The images of an article are no longer shared with other articles (a shared header
  image is copied per article; the "same content" check keeps it to one copy per article).
- − Approval writes files: it needs the time and disk checks, and a failed copy must stop
  the approval or keep the user path.

### C. A convention of the site, as in JDocManual's translated images

Map the user's folder to a site folder by a rule the site already has, for instance
`images/<language>/<section>/...` as the JDocManual / user guide's translated images
(`images/en/...`, `images/nl/...`), and copy on approval as in B.

- + Fits a site that already orders its images (e.g. per language for translations).
- − Needs a rule per site: a plugin option (a pattern with `{id}`, `{alias}`, `{catid}`,
  `{language}`) or a small event for a site plugin to decide.

### D. Do not copy: let the author choose from a shared folder

Configure Restricted FS (or a second adapter) so that authors also see a shared,
read-only folder.

- + No copies at all.
- − Restricted FS 1.4.0 has no shared or read-only folder: it would need a change there.

### Recommendation

B, with the folder as a pattern option (default `images/articles/{id}`), which also covers
C. Until then A works, and nothing in the draft or the history depends on the choice: the
copy-back is the only place that would change.

## Open questions for Herman

1. Which option (A–D), and which folder pattern?
2. Should discarding a revision delete the copies in `revision-<id>` (they may be used
   by nothing else)?
3. Should Authors be jailed by default on the user guide / magazine sites (Restricted
   FS's default jails only Registered, directly)?
