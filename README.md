# Workflow - Revision

A Joomla 6 workflow plugin: **revise a published item without unpublishing it**, in the
workflows you choose.

A transition with the action *Revision: draft* makes a draft copy of a published article.
The article itself stays published, in its stage, as it was. The draft is edited, sent
for review and, when a transition with *Revision: approved* is run on it, copied back over
the original. The draft's version history becomes part of the original's, and the draft is
deleted.

```
 Published ──Start revision──▶ (the original stays Published)
                               + draft copy in "Revision Draft"
                                  │  edit, save, ...
                                  ▼
                               draft in "Revision Review"   ◀──Back to draft──
                                  │
                              Approve revision
                                  ▼
                               copied back over the original; draft deleted
```

## What is copied, and what is kept

The draft is a new item of the reviser: unpublished, not featured, in the Revision Draft
category, with its own asset (permissions), its own workflow association, a unique alias
(`<alias>-revision`, `-revision-2`, ...), and the original's tags and custom field values.

On approval only the **content** goes back: title, text, images, URLs, attributes, meta
data, note and the custom field values and tags. The original keeps its ID, alias,
category, state, featured, author, publishing dates, access, language, hits and ordering.
The save goes through the component's model, so it is a normal edit: a new version
("Revision approved" as note), Smart Search, cache and the usual save events.

The versions of the draft are moved to the original (and rewritten to carry the original's
ID, category and alias), so the history shows each step of the revision.

## The original is locked during its revision

An item in revision can only change through its revision (**Lock During Revision**, on by
default). Until the revision is approved, or its draft is trashed, nobody can save the
original, run another transition on it, publish, unpublish, feature or trash it; Super
Users neither. A second revision of it is refused too. Its edit form says so, and names
the draft. To change the original otherwise, end the revision first: trash its draft.

The lock covers what Joomla lets a plugin refuse. Not locked: the **Batch** actions of the
articles list (access, language, category, tags, workflow stage; Joomla gives a workflow
plugin no way to stop them), ordering, and changes made outside Joomla. On approval the
original keeps its own access, language and category, and gets the draft's tags. A batch
change counts as a change of the original: approval then does what **Changed During
Revision** says.

The lock is on as soon as a site is updated to 1.1.0, also for revisions already running.

## When the lock is off

With **Lock During Revision** off, the original can be edited while its revision is in
progress. The option **Changed During Revision** decides what approval does then. (With the
lock on, the option is hidden, but its stored value still applies to changes the lock does
not cover.)

- *Ask for confirmation* (default): the first approval is refused with a message; running
  the transition again copies the revision back;
- *Warn*: approve, with a warning;
- *Refuse*: never copy back over a changed original; discard the revision and start a
  new one from the changed original.

## Ending a revision

Trashing or deleting the draft ends the revision (a transition that trashes it, for
instance "Discard revision"). The original stays as it is.

## Who may start a revision

- By default only the **author** (`created_by`) of the article.
- **May Revise Their Own Items** limits that to authors in some user groups.
- **May Revise Items of Others**: user groups that may revise any article (editors).
  They must also be allowed to see it: its access level and its category's.
  Groups count with their child groups, so choosing *Author* lets every author (and every
  editor and publisher) revise any article they can see, as on a documentation site where
  everybody may improve any page; leave it empty where authors may only revise their own
  articles, as in a magazine. When the revision is approved, only the content is copied
  back: the article keeps its original author.
- In all cases the user must also be allowed to execute the transition
  (`core.execute.transition`), as for any transition; Super Users always may.
- **Revise Only in Language** (default: all languages): only articles in this language
  are revised, for a site where the other languages are translations of it, as on a
  documentation site written in English and translated from there. There is no Revise
  button on the other articles, My articles says they are not revised, and the revision
  transition is refused for them, also for Super Users (in the administrator it is still
  offered, and refused when the article is saved; changing the language in the same
  save does not help). Choose *Source language of
  Translator Feedback* to follow the source language set in the options of the
  Translator Feedback component (`com_translations`); without that component, enabled,
  this means all languages. Articles for *All* languages may always be revised, and a
  revision that has already started can be finished.

## How an author starts one

Two ways, see [docs/selecting-articles.md](docs/selecting-articles.md):

- a **Revise** link on an article on the site, at the right where the Edit link was, which starts the
  revision and opens the draft in the frontend editor; when the revision exists, it
  becomes *Continue your revision*. The plugin **Content - Revision**, which comes in the
  package, puts it there; no template override is needed;
- a **My articles** page: `index.php?option=com_ajax&group=workflow&plugin=revision&format=html&task=list`
  (link it from a menu item of type *System Links → URL*), listing the user's drafts and
  their published articles with a Revise button. Users in **May Revise Items of Others**
  (and Super Users) also get **Revise Any Article** there: a search by title through
  all published articles they may revise, each with its Revise button.

## The Edit link goes

In the workflows of the plugin a published article is changed through a revision, so
**Replace the Edit Link** (on by default) takes away its Edit link on the site, in the
article, category and featured views, for everybody, Super Users too; the Revise button
takes its place for whoever may revise it. Drafts and articles that are not yet published
keep their Edit link. This hides the link only: who may edit the article can still do so
in the administrator.

## Letting every author revise every article

As on a documentation site where everybody may improve any page:

1. **May Revise Items of Others**: *Author* (Editors and Publishers count with it, as
   child groups; add Manager or Administrator if they should too);
2. the *Start revision* transition (Revision action *draft*): executable by Authors
   (*Execute Transition* in its permissions);
3. the *Submit revision* transition: executable by Authors; the approving transition by
   Editors or Publishers;
4. the Revision Draft category: Authors may *Edit Own* there, so they can edit the drafts
   they make.

## Images and Restricted FS

When the [Restricted FS](https://github.com/dgrammatiko/restrictedfs) plugin jails the
reviser in their own media folder, they cannot pick the article's existing images in the
media field or the editor. With **Copy Media for Restricted Users** on, the images the draft
refers to outside the reviser's folder are copied into
`<their folder>/revision-<article id>/` and the draft refers to the copies. Only files of
the types and sizes the Media component allows for uploads are copied. On approval the
paths are kept as they are in the draft. See [docs/images.md](docs/images.md) for how
Restricted FS works and the options for the final image folder.

## Included and excluded workflows

Like Joomla's own workflow plugins, the plugin can be limited to components (Allowed /
Forbidden Extensions). It can also be limited to workflows:

| Included Workflows | Excluded Workflows | The plugin works in |
|---|---|---|
| empty | empty | all workflows |
| some | empty | only those |
| empty | some | all except those |
| some | some | the included ones that are not excluded |

A workflow cannot be both included and excluded: the plugin form refuses to save that. The
plugin only works in workflows of components that have categories.

## Installing

Download the zip of the latest [release](https://github.com/HermanPeeren/plg_workflow_revision/releases)
(`pkg_workflow_revision-<version>.zip`) and install it in System → Install → Extensions.
It installs the package with the plugins Workflow - Revision and Content - Revision. A
site with Workflow - Revision 1.2.0 or older on its own gets the package as its update;
Content - Revision is then enabled with it.

On a new site both plugins are installed **disabled**. First:

1. create the categories **Revision Draft** (and optionally **Revision Review**), not
   accessible to visitors, in the workflow's category tree;
2. set them, the workflows and the other options in Plugins → Workflow - Revision;
3. in the workflow: a stage for the draft (and one for review), and transitions with the
   Revision action: *draft* from Published to the draft stage (executable by authors),
   *review*, and *approved* back to Published (executable by publishers). The draft
   transition needs no category of [Workflow - Category](https://github.com/HermanPeeren/plg_workflow_category)
   and no publishing action: the draft goes to the Revision Draft category of this plugin,
   and the original keeps its category, state and featured (a category, state or featured
   that such a transition sets on the original is put back, with a warning). The
   *review* transition may have a category: it moves the draft;
4. enable Workflow - Revision and Content - Revision. A template override of the article
   layout from 1.2 (`templates/<template>/html/com_content/article/default.php` with
   `onWorkflowRevisionButton`) is no longer needed; remove it (if it stays, the button is
   still shown once).

Then enable the plugin.

Requires Joomla 6.1 or later and PHP 8.3 or later.

## Known limits

See [docs/development.md](docs/development.md#known-limits). Development:
[docs/development.md](docs/development.md); security:
[docs/security-review.md](docs/security-review.md).

## Origin

A rewrite of the revision plugin in
[workflow-plugins](https://github.com/HermanPeeren/workflow-plugins), with the shared
workflow filter of [Workflow - Category](https://github.com/HermanPeeren/plg_workflow_category).

## License

GNU General Public License version 3 or later; see [LICENSE](LICENSE).
