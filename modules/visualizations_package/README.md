# Visualization package import

This optional module reviews a private ZIP before an editor creates or
replaces a moderated Media draft. It does not upload a dataset to a portal,
publish Media or grant access to a file.

## Prepare a site

1. Configure private storage outside the public web root, a PHP temporary
   directory with sufficient capacity and the PHP ZIP extension. Configure
   [Upload Guard](https://www.drupal.org/project/upload_guard) with a working scanner, fresh signatures and a positive
   maximum byte limit. Verify private download enforcement.
2. Enable Visualizations and the package import module. Enable [3D Models](https://www.drupal.org/project/models_3d) for
   glTF or [ArcGIS](https://www.drupal.org/project/arcgis) for shapefiles. Each installed provider must include its
   package validator.
3. Create a file-backed Media type with the machine name `visualization_package`.
   Use a private file field with file descriptions enabled. Allow `gltf` for
   converted models, `zip` for datasets or both. Attach a moderation workflow
   with an unpublished, non-default draft state named `draft`.
4. Grant trusted editors **Review and import visualization packages** and
   the corresponding Media, field and draft transition permissions. Check
   replacement access separately, including pending revision access.
5. Run Drupal cron regularly. A dedicated scheduler every few minutes lets
   authors review large uploads promptly. Keep temporary files long enough
   for the queue and review periods. Budget for the archive, temporary
   extraction, model conversion and a fresh inspection on confirmation.

## Review an upload

Open **Content → Import a visualization package**. Select one standard
ZIP containing one glTF with all local resources, or one matching SHP,
SHX, DBF and PRJ set with an optional CPG. Use simple relative names.
Omit extra files, nested archives, links, encryption and archive comments.
Limits include 32 entries, 32 MiB for both the ZIP and total expanded data
and a maximum compression ratio of 100 to 1 per file. Upload, scanner and
format limits can be lower.

Leave the replacement field empty for new Media. Choose **Preview package**.
Small archives are inspected immediately. At 4 MiB or larger, the archive
waits in private storage. Return to the import page and use **Check status**.
Only the editor who uploaded the file can see the preview. Each editor
can have one background request at a time. Cancel a pending request or preview to remove the
temporary upload. If an inspection is running, wait for it to finish and
retry cancellation.

Check the names and format details, supply a Media name and meaningful text
alternative, then choose **Save draft**. For a shapefile, authors who may
draft attribute tables can select DBF fields, a caption and a screen-reader
summary. That table is stored unpublished for review and is never published
by this import. Confirmation scans the ZIP and each member again in the
foreground, verifies the reviewed digest and checks permissions and the
latest target revision. A changed upload or stale revision requires a new
review. A replacement creates a separate draft file and preserves the
previous revision. Use the regular editorial workflow for publication or
rollback.

## Operate and verify

To queue ZIP files of 1 MiB or more, add this line to `settings.php`.

    $settings['visualizations_package_background_bytes'] = 1048576;

Drupal limits the threshold to between 1 byte and 4 MiB and applies to the ZIP
size before expansion. The same scanning and validation limits apply to
both paths. Drupal cron starts at most two pending inspections per run and
checks up to 25 expired requests. It stops starting work after 30 seconds.
An active inspection can take longer and remains subject to scanner limits.
The review shows the exact deadline and time zone for saving the draft.
Pending requests expire after four hours. Results stay available for 15
minutes after inspection. Expired results cannot be confirmed even before
the next cleanup. Failed inspections discard the temporary upload. The
queue stores identifiers and review metadata only.

Run the kernel tests with both format providers installed. On a test
site, verify cron processing, cancellation, restricted downloads and cleanup
with the actual scanner and storage adapter before enabling the workflow.
Verify the confirmed Media remains unpublished and the previous published
file still works. To uninstall, first migrate retained files and clear any
temporary package uploads while download enforcement remains enabled.

Confirmation checks the stored editor account and current revision again
after scanning. If the account is blocked, a role is removed, or the review
expires before the draft is saved, the import stops. Start a new review
after resolving the access or timing issue. Published files stay in place.
