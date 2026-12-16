# Release Notes for Craft Sendcloud Plugin

## Unreleased

### Fixed

 - Batch printing now checks Sendcloud's shipment documents after a label PDF `not_found` response and waits up to 25 seconds for labels still being generated, without retrying label creation.
 - All parcel IDs from accepted asynchronous label requests are retained for subsequent print attempts, including multicollo shipments and partial creation failures. Existing parcel references are reused even with a stale `NO_LABEL` status.
 - Batch printing reports partial failures, announcement errors and timeouts explicitly, with privacy-safe order and parcel references in its error logs.

## 5.1.0 - 2026-12-01

### Changed

  - The `token` column of `sendcloud_integrations` is now a `text` column. A migration widens it and encrypts existing credentials

### Fixed

 - Fixed checking linked order in the status webhook from the `external_order_id` with the order number ([#39](https://github.com/white-nl/commerce-sendcloud/issues/39))
 - Fixed shipping option lookups for secondary stores using the primary store's Sendcloud integration, which could store the primary store's shipping data in the secondary store's cache.
 - Saving a status mapping with a missing or invalid store ID now returns a 404 instead of an error.

### Security

 - Fixed a high issue where the `parcel_status_changed` webhook could update or delete order sync records belonging to a different store. The webhook now only acts on orders that belong to the store of the authenticated integration.
 - Fixed a high missing authorization check in the store settings controller. The connect, refresh, disconnect, integration status and shipping options actions now require the `commerce-sendcloud-manageStoreSettings` permission.
 - Fixed a medium issue where the service point could be set on a cart that didn't belong to the current session. `cart/set-service-point` now only updates the caller's own cart.
 - Fixed medium a CSRF weakness in the Sendcloud CP order actions. "Push to Sendcloud", bulk push and bulk print labels now accept POST requests only. Previously they also accepted GET requests, which skip Craft's CSRF token check. A cross-site link could trigger a push or label creation for a logged-in user who had the permission.
 - Fixed a medium stored XSS vulnerability where a `javascript:` (or other non-http(s)) tracking URL received from Sendcloud could run when a control panel user clicked the tracking number. Tracking URLs are now only stored and rendered if they are absolute `http`/`https` URLs, and the tracking link in the order details panel now uses `rel="noopener noreferrer"`.
 - Sendcloud API secrets and webhook tokens are now encrypted at rest using the Craft security key.
 - The webhook token is now compared with `hash_equals()`.

## 5.0.5 - 2026-11-26

### Fixed

 - Fixed incorrect batch generation of shipping labels.

## 5.0.4 - 2026-07-06

### Fixed

 - Correctly catch execptions during label creation and show in cp notice ([#37](https://github.com/white-nl/commerce-sendcloud/issues/37))

## 5.0.3 - 2026-06-23

### Fixed

 - Fixed an issue with setting the order item weight incorrectly

## 5.0.2 - 2026-06-18

### Fixed

 - Fixed status webhook not finding parcel to update order status

## 5.0.1 - 2026-06-15

### Fixed

 - Fixed an error when getting the shipping label for the first time ([#34](https://github.com/white-nl/commerce-sendcloud/issues/34)

## 5.0.0 - 2026-06-10

### Added

 - Added `white\commerce\sendcloud\controllers\cp\OrderController`.
 - Added `white\commerce\sendcloud\services\OrderItems` and `white\commerce\sendcloud\services\OrderItems::EVENT_CREATE_ORDER_ITEM`.
 - Added `white\commerce\sendcloud\services\OrderSync::EVENT_CREATE_ORDER_DETAILS` and `white\commerce\sendcloud\services\OrderSync::EVENT_AFTER_VALIDATE_ORDER`.
 - Added `white\commerce\sendcloud\events\OrderDetailsEvent` and `white\commerce\sendcloud\events\ValidateOrderEvent`.
 - Added `white\commerce\sendcloud\enums\ExportType`.
 - Added `white\commerce\sendcloud\models\Order`, `white\commerce\sendcloud\models\OrderDetails`, `white\commerce\sendcloud\models\OrderItem`, `white\commerce\sendcloud\models\CustomsInformation`, and `white\commerce\sendcloud\models\Price`.
 - Added the `skipUnmappedShippingMethods` setting to skip automatic order pushes when no Sendcloud shipping option is mapped for the order shipping method.
 - The order shipping method handle is sent to Sendcloud, which can be used in a Sendcloud Shipping Rule to better handle unmapped shipping methods.

### Changed

 - Migrated from the sendcloud V2 API to the new V3 API, which includes a new order-based label creation flow.
 - Renamed `craft.commercesendcloud.getShippingMethods(cart.store)` to `craft.commercesendcloud.getShippingOptions(cart.store)`.
 - Renamed `white\commerce\sendcloud\models\ShippingMethod` to `white\commerce\sendcloud\models\ShippingOption`.
 - Updated routes and CP/order actions to use the new order controller and order-based label flow.
 - Updated bulk label printing to support creating missing labels in batches before downloading a combined PDF.
 - Updated `white\commerce\sendcloud\client\SendcloudClient::getLabelsPdf()` to accept parcel ID arrays and `::getReturnPortalUrl()` to accept a parcel ID.
 - Updated event hooks for the new order model flow:
   - `OrderSync::EVENT_CREATE_ORDER_DETAILS` now emits `OrderDetailsEvent` with both `orderDetails` (Sendcloud payload model) and `order` (Craft Commerce order), replacing the old parcel event flow.
   - `OrderItems::EVENT_CREATE_ORDER_ITEM` now emits `OrderItemEvent` with `orderItem` and `lineItem`, replacing `ParcelItems::EVENT_CREATE_PARCEL_ITEM`.
   - `OrderSync::EVENT_AFTER_VALIDATE_ORDER` emits `ValidateOrderEvent` (`order`, `isValid`) before queueing sync, allowing integrations to short-circuit auto-sync logic.
   - `OrderSync::EVENT_AFTER_CREATE_ADDRESS` remains available and emits `AddressEvent` with `craftAddress` and `sendcloudAddress`.

### Removed

 - Removed `white\commerce\sendcloud\controllers\cp\ParcelController`.
 - Removed `white\commerce\sendcloud\services\ParcelItems`.
 - Removed `white\commerce\sendcloud\models\ParcelItem`.

## 4.2.0 - 2026-02-26

> [!WARNING]
> The webhook endpoint has changed, Refresh your Integration in the Sendcloud store settings to update the webhook URL.

### Fixed

 - Fixed the broken webhook since Craft 5.9.x ([#31](https://github.com/white-nl/commerce-sendcloud/issues/31))
 - Fixed an issue where the logger dispatcher was not present when running tests ([#29](https://github.com/white-nl/commerce-sendcloud/pull/29))

## 4.1.2 - 2025-11-20

### Fixed
- Fixed service point ID not being set correctly when creating a label for a service point shipment.

## 4.1.1 - 2025-11-17

### Fixed

 - Fixed an issue where the parcel items were missing `hsCode` and `originCountry` fields ([#26](https://github.com/white-nl/commerce-sendcloud/issues/26)).
 - Fixed an issue where the parcel address was missing its `house_number` and `country_state` in certain situations ([#26](https://github.com/white-nl/commerce-sendcloud/issues/26)).

## 4.1.0 - 2025-04-07

### Added

 - Added support for the Country of origin and Harmonized System Code that is included in the Inventory items.

### Fixed

 - Wrong url used in settings page
 - Fix weight calculation when weightUnit is grams ([#24](https://github.com/white-nl/commerce-sendcloud/issues/24)

## 4.0.1 - 2024-10-31

### Fixed

 - Fix weight calculation when weightUnit is grams ([#24](https://github.com/white-nl/commerce-sendcloud/issues/24))

## 4.0.0 - 2024-09-23

### Added

 - Added Craft CMS 5 and Craft Commerce 5 compatibility.
 - Added multi-store support.
 - Added the "Manage sendcloud store settings" permission.
 - Added `white\commerce\sendcloud\services\ParcelItems::EVENT_CREATE_PARCEL_ITEM`.
 - Added the `applyShippingRules` setting to define if shipping rules in Sendcloud should be applied before creating the label.
 - Added the `labelFormat` setting to define the format of the labels.
 - Added `white\commerce\sendcloud\enums\LabelFormat`.
 - Added `white\commerce\sendcloud\enums\ParcelStatus`.
 - Added `white\commerce\sendcloud\enums\SendcloudExceptionCode`.
 - Added `white\commerce\sendcloud\enums\ShipmentType`.
 - Added an option to update the Sendcloud integration.
 - Added `white\commerce\sendcloud\cp\StoreSettingsController`.
 - Added `white\commerce\sendcloud\events\ParcelEvent`.
 - Added `white\commerce\sendcloud\events\ParcelItemEvent`.
 - Added `white\commerce\sendcloud\exception\SendcloudClientException`.
 - Added `white\commerce\sendcloud\exception\SendcloudRequestException`.
 - Added `white\commerce\sendcloud\exception\SendcloudStateException`.
 - Added `white\commerce\sendcloud\models\Parcel::$contract`.
 - Added `white\commerce\sendcloud\models\Parcel::$requestLabel`.
 - Added `white\commerce\sendcloud\models\Parcel::$email`.
 - Added `white\commerce\sendcloud\models\Parcel::$shippingMethod`.
 - Added `white\commerce\sendcloud\models\Parcel::$insuredValue`.
 - Added `white\commerce\sendcloud\models\Parcel::$totalOrderValueCurrency`.
 - Added `white\commerce\sendcloud\models\Parcel::$totalOrderValue`.
 - Added `white\commerce\sendcloud\models\Parcel::$quantity`.
 - Added `white\commerce\sendcloud\models\Parcel::$shippingMethodCheckoutName`.
 - Added `white\commerce\sendcloud\models\Parcel::$toPostNumber`.
 - Added `white\commerce\sendcloud\models\Parcel::$senderAddress`.
 - Added `white\commerce\sendcloud\models\Parcel::$customsInvoiceNr`.
 - Added `white\commerce\sendcloud\models\Parcel::$customsShipmentType`.
 - Added `white\commerce\sendcloud\models\Parcel::$reference`.
 - Added `white\commerce\sendcloud\models\Parcel::$externalReference`.
 - Added `white\commerce\sendcloud\models\Parcel::$toServicePointId`.
 - Added `white\commerce\sendcloud\models\Parcel::$totalInsuredValue`.
 - Added `white\commerce\sendcloud\models\Parcel::$shipmentUuid`.
 - Added `white\commerce\sendcloud\models\Parcel::$parcelItems`.
 - Added `white\commerce\sendcloud\models\Parcel::$isReturn`.
 - Added `white\commerce\sendcloud\models\Parcel::$length`.
 - Added `white\commerce\sendcloud\models\Parcel::$width`.
 - Added `white\commerce\sendcloud\models\Parcel::$height`.
 - Added `white\commerce\sendcloud\models\Parcel::$requestLabelAsync`.
 - Added `white\commerce\sendcloud\models\Parcel::$applyShippingRules`.
 - Added `white\commerce\sendcloud\models\Parcel::$returnSenderAddress`.
 - Added `white\commerce\sendcloud\models\Parcel::$parcelStatus`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$productId`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$properties`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$itemId`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$returnReason`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$returnMessage`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$midCode`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$materialContent`.
 - Added `white\commerce\sendcloud\models\ParcelItem::$intendedUse`.
 - Added `white\commerce\sendcloud\models\ShippingMethod`.
 - Added `white\commerce\sendcloud\models\StatusMapping`.
 - Added `white\commerce\sendcloud\services\ParcelItems`.
 - Added `white\commerce\sendcloud\services\StatusMapping`.

### Removed

 - Removed the `jouwweb/sendcloud` dependency
 - Removed `white\commerce\sendcloud\client\JouwWebSendcloudAdapter::EVENT_AFTER_CREATE_ADDRESS`. `white\commerce\sendcloud\client\SendcloudClient::EVENT_AFTER_CREATE_ADDRESS` should be used instead.
 - Removed `white\commerce\sendcloud\client\JouwWebSendcloudAdapter::EVENT_BEFORE_SET_PARCEL_WEIGHT_EVENT`. `white\commerce\sendcloud\client\SendcloudClient::EVENT_BEFORE_PUSH_PARCEL` should be used instead.
 - Removed the `pluginNameOverride` setting.
 - Removed `white\commerce\sendcloud\client\JouwWebParcelNormalizer`.
 - Removed `white\commerce\sendcloud\client\JouwWebSendcloudAdapter`.
 - Removed `white\commerce\sendcloud\client\SendcloudInterface`.
 - Removed `white\commerce\sendcloud\client\WebhookParcelNormalizer`.
 - Removed `white\commerce\sendcloud\events\ParcelWeightEvent`.
 - Removed `white\commerce\sendcloud\models\Parcel::$servicePointId`. `white\commerce\sendcloud\models\Parcel::$toServicePointId` should be used instead.
 - Added `white\commerce\sendcloud\models\Parcel::$shippingMethodId`.
 - Added `white\commerce\sendcloud\models\Parcel::$statusMessage`.
 - Added `white\commerce\sendcloud\models\Parcel::$statusId`.

## 3.1.0 - 2024-04-24

### Added

 - Added an `EVENT_BEFORE_SET_PARCEL_WEIGHT` event to manipulate the parcel weight

## 3.0.2 - 2024-03-11

### Fixed
- Fixed pushing a order to sendcloud when the address has an administrativeArea

### Added
- Added new Sendcloud statuses

## 3.0.1 - 2023-12-11

### Fixed
- Fixed pushing a order to Sendcloud when it doesn't have a sendcloud shipping method

## 3.0.0 - 2023-10-16

### Added
- Added the EVENT_AFTER_CREATE_ADDRESS

### Changed
- Updated `jouwweb/sendcloud` to 5.0.1
- The country is now getting send as city if the Craft address doesn't have a locality ([#15](https://github.com/white-nl/commerce-sendcloud/issues/15))
- AddressLine2 is no longer used for houseNubmer. Use the new event to manipulate the data if needed ([#16](https://github.com/white-nl/commerce-sendcloud/issues/16))

### Fixed
- The postalCode is now set as empty string when not available ([#17](https://github.com/white-nl/commerce-sendcloud/issues/17))
- Updated the example-templates to work again with the commerce example-templates

## 2.2.1 - 2023-06-22

### Fixed
- Fixed a typo on the settings page

## 2.2.0 - 2023-06-22

### Added
- Added an option to configure the Sendcloud order number ([#1](https://github.com/white-nl/commerce-sendcloud/issues/1))
- Added a setting to set the queue jobs priority

## 2.1.3 - 2023-04-04

### Changed
- Updated `jouwweb/sendcloud` to 3.10.2

### Fixed 
- Fixed missing countryStateCode in shipping address ([#12](https://github.com/white-nl/commerce-sendcloud/issues/12)) 

## 2.1.2 - 2022-07-13

### Fixed
- Fixed an error with setting up the integration if the CP runs on a separate domain

## 2.1.1 - 2022-06-15

### Fixed
- Fixed an error that could occure when installing the plugin.

## 2.1.0 - 2022-06-08

### Changed
- Moved the creation of Sendcloud parcels to a queue job

## 2.0.0 - 2022-05-31

### Added
- Added Craft CMS 4 and Craft Commerce 4 compatibility
- Added caching for retrieving the shipping methods from Sendcloud

## 1.0.5 - 2022-02-23

### Changed
- Total order value added to the parcel data.
- Address line 3 now gets appended to the house number.

## 1.0.4 - 2021-11-09

### Fixed
- Total order weight calculation fixed.

## 1.0.3 - 2021-09-13

### Fixed
- Remove service point information if the shipping method doesn't match any Sendcloud method

## 1.0.2 - 2021-08-13

### Fixed
- Proper weight unit conversion depending on your Craft settings.

## 1.0.1 - 2021-07-12

### Added
- Customs invoice number and shipment type support.

### Changed
- Dependencies updated to improve Guzzle version compatibility.
- Plugin settings is now using order status handles instead of IDs to provide better inter-environment compatibility. **Please double-check your plugin settings after upgrading.**

### Fixed
- Race condition in the webhook handler.

## 1.0.0 - 2021-07-05

- Initial release.
