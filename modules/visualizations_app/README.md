# Interactive applications

A curator has a virtual tour with its own navigation, captions and floor
plan. Upload the complete static tour once, preview it and reuse it on
several pages. The site keeps the original package and records the selected
start page with the Media revision. Visitors choose when to open the tour.

Choose [3D Models](https://www.drupal.org/project/models_3d) for a model
or a collection of parts that needs a viewer. Choose this optional
[Visualizations](https://www.drupal.org/project/visualizations) module
when a trusted publisher supplies the interface and browser code too.
An application needs a separate host even for previews. A site that only
displays models can leave this module off.

## Choose the access policy

| Option | What the site needs | What changes for the visitor |
| --- | --- | --- |
| Preview and placement | [Visualizations](https://www.drupal.org/project/visualizations), core Media, Node and Layout Builder, [Upload Guard](https://www.drupal.org/project/upload_guard), a working scanner, local private files, PHP ZIP and an isolated host | Visitors see an accessible summary when they may view the published Media. New launches start disabled. |
| Standard launch | An administrator enables launches. The visitor needs access to the published Media and its fields. | A temporary address allows requests for all supported assets. Anyone who obtains the address may reuse it until withdrawal or expiry. Use only for material you can share. |
| Protected file requests | Enable **Protect each application file request**. Grant **Open protected interactive applications**. Use core database sessions, PHP cURL on the isolated host, a direct callback to Drupal and a browser that allows secure cookies in the frame. | Visitors sign in. A copied address alone cannot open the app. Drupal checks access on each file request. A failed check stops delivery. |
| Additional role restrictions | Enable [File Gate](https://www.drupal.org/project/file_gate) and select one or more roles. The tested [1.17.2 release](https://www.drupal.org/project/file_gate/releases/1.17.2) requires Drupal 11.4 or later on the supported 11.x line and PHP 8.3 or later. | In addition to protected access, the visitor must have at least one selected role. A missing plugin denies access when roles are configured. Reviewers also need a selected role to preview. |

Configure these options under **Configuration → Media → Interactive
applications**. They apply to all applications on this site. Protect the
Media item itself if the title or summary is sensitive. The reader checks
do not change the visibility of ordinary page text.

The optional [File Gate](https://www.drupal.org/project/file_gate)
integration uses its **Authenticated access** method. It does not mint a
download link or enable other methods such as purchases or passcodes.
Leave the [File Gate](https://www.drupal.org/project/file_gate) setting off for the application ZIP field. A separate
gate on the original file, including a gate on another referencing field,
prevents the application from using it. Check existing file delivery
policies before sharing the source across Media types.

## Before you upload

Use a static site build with at least one HTML page and all its local
resources. Include only material that everyone with access may receive.
**Every file in the ZIP is readable during a launch**, including unused
files, source maps and data. Keep keys, personal information and private
source out of the distribution. Retain your original source separately.

The host serves files to a sandboxed frame. It permits local scripts,
inline code, local data requests and downloads. It blocks external resource
requests, workers, form submissions and nested frames. Links may still
navigate the frame. Test the code and its dependencies before approving
it. Browser storage belongs to a single launch. Closing and opening a new
launch starts a fresh session. Changes inside the application do not
update the Media item. Server programs, remote APIs, sign-in and shared
state require separate integration.

Use one standard ZIP with stored or deflated files, no encryption, archive
comment, hidden files, links or nested archives. Allow up to 1,024 entries
including folders, 64 MiB for the upload and each file, 192 MiB expanded
and a maximum compression ratio of 200 to 1. Site limits may be lower.
See [the supported file types](src/Package/AppArchive.php). If a package
fails review, keep the original and ask the author for a compatible build.

## Create and place an application

1. Open **Content → Media → Add media → Interactive application**. Enter
   a name, upload the ZIP and write a summary that explains the essential
   information to someone who cannot run the application.
2. Select **Review package**. Check the inventory, empty files, missing
   references and outside addresses. These checks can miss dynamic paths.
3. Choose the start page. Most complete pages already load their own
   scripts. Select a startup script only for a page that needs one. For
   example, a supplied HTML fragment may need a separate script to start
   its tour. If assets use a fixed folder such as `/exhibits/tour/`,
   choose **Use suggested path** when available or enter the path. Leave
   it blank for relative links. The host maps requests to packaged files
   without rewriting the ZIP.
4. Choose **Preview application**. Check keyboard navigation, phone layout,
   downloads, links and the return to the page. Preview again after changing
   a launch option. Confirm trust only after checking the result.
5. Save an unpublished version or choose **Published** when ready. In
   Layout Builder, choose **Add block → Interactive application from Media**,
   search by name and save the layout. Check the saved page as a visitor.
   Repeat on another page to reuse the same item. Media Library can select
   existing items. Use the full Media form for new uploads.
6. To replace a package, edit the same Media item and review the new ZIP.
   Publishing affects every placement. Keep the prior revision for recovery.
   To withdraw the item, edit it, clear **Published** and save with the
   current ZIP. You can do this without opening the application.

## Set up the site

Install [Upload Guard](https://www.drupal.org/project/upload_guard) and
configure its scanner before enabling Interactive applications. Check
the effect of the scanner on other site uploads. Provide the PHP ZIP
extension, local private files outside the document root and enough time
and temporary space for the full ZIP and each nonempty member to pass
inspection. A successful scan cannot establish that application code is
trustworthy.

Grant **Review and run uploaded interactive applications** only to trusted
publishers who have the corresponding Media permissions. Give site builders
**Configure interactive application placements** and their usual layout
permissions. Limit **Administer interactive applications** to administrators.

### Deploy the isolated host

Use a separate HTTPS site on an independent registrable domain with no
shared cookies, login, applications or trusted services. For example, use
`www.example.org` for Drupal and reserve `*.apps.example.net` for launches.
Configure wildcard DNS and TLS. Never route the application domain to
Drupal or serve the staging folder directly.

Set the following deployment values in Drupal's settings file.

```php
$settings['visualizations_app'] = [
  'parent' => 'https://www.example.org',
  'origin' => 'https://apps.example.net',
  'directory' => '/srv/private/application-sessions',
];
```

- Use exact origins without trailing slashes. Keep the dedicated staging
  directory outside the web root. Only Drupal should write to it. Give
  the isolated process read-only access to staged files, which Drupal
  creates with private permissions. Mount the same directory read-only
  with matching user IDs in an isolated container. Run Drupal cron to
  clean up expired files.
- Deploy [the router](runtime/router.php) with
  [AppArchive.php](src/Package/AppArchive.php) in the same relative
  locations. Send every request on the wildcard host to the router as
  the only PHP entry point. Preserve the request URI and host. Supply
  `APP_PARENT`, `APP_ORIGIN` and `APP_DIRECTORY` to the process, matching
  the values above. Keep Drupal credentials, private originals and the
  Drupal codebase out of that process.
- Preserve response headers. Disable caching, directory listings, redirects
  and analytics on the isolated host. Keep launch hostnames out of logs.
  Each random address grants temporary access to its package. Allow the
  wildcard origin in the Drupal page's frame and connection policies for
  the preview and launch checks. Check proxy limits and request rates.
- Open **Configuration → Media → Interactive applications**. Set the file
  request lifetime from 1 to 60 minutes. Test a harmless package before
  allowing new visitor launches. Leaving launches off keeps the accessible
  summary available. Changing launch permissions in these settings ends active file
  sessions. Shortening the lifetime affects new launches. Access changes cannot recall files a browser already has.

Test a second launch, expiry, unpublishing and the anonymous view. A
visitor who can launch a public application should still be denied the
original ZIP. If the host is unavailable, check DNS, TLS, storage access
and browser policies. Keep the summary useful throughout an outage.

### Verify protected delivery

The isolated host must reach the exact Drupal parent origin at
`/interactive-application/check` by POST without a redirect. The router
sends a short-lived server credential in the body. Never log request
bodies, credentials or cookies. Do not cache decisions. Allow the browser
to POST to `/.session` on the launch host and send HEAD and GET requests
for packaged files. Keep the host's TLS and certificate checks enabled.

Each protected launch uses a dedicated [secure, partitioned
cookie](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie).
The browser does not send its Drupal session cookie to the application
host. If the browser blocks the launch cookie or the host cannot reach
Drupal, the application stays closed. A deployment with a custom session
store needs a compatible session check before using this mode.

Test an authorized account, a signed-out visitor and a second browser
using a copied address. Sign out in the original browser and request a
new asset. It should fail. Test a role change if you use
[File Gate](https://www.drupal.org/project/file_gate). Each protected
file adds a Drupal request. Measure with a representative package before
rollout. After changing deployment overrides, invalidate existing
sessions on the isolated host before reopening access. Revoking access
cannot erase files a visitor has already received.
