Craft Sendcloud Plugin
======================

Sendcloud plugin for Craft CMS, official version by WHITE Digital Agency

Requirements
------------

* This plugin requires Craft CMS 5.2.0 or later
* This plugin requires Craft Commerce version 5.0.0 or later
* A valid [Sendcloud account](https://panel.sendcloud.sc/accounts/signup?r=500) is required
* The Craft website should be publicly accessible


Installation
------------

To install Sendcloud plugin for Craft CMS, follow these steps:

1. Open your terminal and go to your Craft project:
    ```
    cd /path/to/project
    ```

2. Then tell Composer to load the plugin:
    ```
    composer require white-nl/commerce-sendcloud
    ```

3. Install the plugin via `./craft install/plugin commerce-sendcloud` via the CLI, or in the Control Panel, go to **Settings** → **Plugins** and click the **“Install”** button for the Sendcloud plugin.

You can also install the Sendcloud plugin for Craft CMS via the Plugin Store in the Craft Control Panel.


Documentation
-------------

[Documentation](https://user-guide.white.nl/sendcloud/)

Batch label printing
--------------------

Batch printing saves all parcel IDs returned by Sendcloud before downloading the
PDF. Retrying a download or printing again reuses those IDs, including when a
webhook still reports `NO_LABEL`. A parcel reference does not prove that a label
document is available. An existing genuinely unannounced parcel is therefore not
automatically announced again: resolve it in Sendcloud rather than risking a
duplicate label. The same duplicate-request guard applies to individual and
queued label creation.

On a PDF HTTP `404` with API code `not_found`, the plugin checks
`GET /api/v3/shipments?ids=...`. It waits only when every requested parcel is
present, there are no shipment errors or cancelled parcels, and some parcels
have no label document yet. Checks are two seconds apart, with a 25-second download/availability budget
including HTTP time. Once the documents are available, the PDF is requested
again. Missing parcels, announcement errors, a 404 for available documents, and
other API errors are not treated as temporary processing states. Failures are
shown in the control panel; batch diagnostics log internal order IDs, parcel IDs
and HTTP status, not API response bodies or credentials.

Partial creation errors stop the PDF download, but accepted parcel references
are saved first. On the next print attempt only orders without parcel references
are submitted. Print at most 20 parcels per PDF and select one store at a time.
Apply Craft's plugin migrations on deployment to add the `labelParcelIds` column.
Older records retain their single saved parcel ID; previously discarded
secondary parcel IDs cannot be reconstructed by this migration.

Sendcloud documents asynchronous acceptance separately from label availability,
the shipment `errors` and `parcels.documents` fields, and filtering shipments by
parcel IDs. It does **not** document a PDF 404 as an unconditional "still
processing" signal. Neither the numeric webhook statuses `999`/`1001`/`1000`
nor `isLabelCreated()` are used as a readiness guarantee. The implementation
depends on the documented document list; it deliberately does not retry missing
shipments or infer readiness from a tracking status. No live carrier requests
are needed for the regression suite: run `php tests/bulk-labels.php` after
`composer install`.

References:
[asynchronous label creation](https://sendcloud.dev/api/v3/ship-an-order/request-a-label-for-one-or-more-orders-asynchronously),
[shipment lookup and parcel-ID filtering](https://sendcloud.dev/api/v3/shipments/retrieve-shipments),
[shipment errors and available documents](https://sendcloud.dev/api/v3/shipments/retrieve-a-shipment),
[bulk document errors and limits](https://sendcloud.dev/api/v3/parcel-documents/retrieve-multiple-parcel-documents).

*Sendcloud for Craft CMS is brought to you by WHITE Digital Agency*
