# Changelog

## 1.0.0 (not released yet)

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
