# Drafts & Revisions

Craft lets editors work on a draft of an element and apply it later. A Many to Many field respects that. Changing the field on a draft doesn't touch any other element. The draft remembers the selection, and the related elements are only updated when the draft is applied.

When the draft is applied, Many to Many checks the permissions of the person who made the selection, not the person who applies the draft. An editor can't get around a missing permission by asking someone else to publish their draft. If the person who made the selection has since lost the permission or been suspended, applying the draft fails with an error until someone with the right permissions takes over the selection.

To take it over, open the draft, change the selection, save the draft, then change the selection back and save again. Craft only submits the fields that have changed, so saving the draft without touching the field isn't enough.

The same applies to nested entries in a Matrix field. Changing a nested entry's Many to Many field while editing its owner's draft waits until the owner's draft is applied.

New entries saved as drafts work the same way. Their relationships are written when the entry is first published.

## Revisions

A revision keeps a record of what the field held when it was created, so you can see which elements were related at that point. Reverting to a revision doesn't change the related elements, because the relationship is stored on each related element's associated field rather than on the element being reverted. To restore an earlier relationship, edit the field after reverting.
