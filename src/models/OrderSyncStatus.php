<?php


namespace white\commerce\sendcloud\models;

use craft\base\Model;
use craft\commerce\elements\Order;
use craft\commerce\Plugin as CommercePlugin;
use craft\helpers\ArrayHelper;
use DateTime;
use white\commerce\sendcloud\enums\ParcelStatus;
use yii\base\InvalidConfigException;

/**
 *
 * @property-read null $servicePointId
 * @property-read Order|null $order
 */
class OrderSyncStatus extends Model
{
    /** @var integer */
    public int $id;

    /** @var integer */
    public int $orderId;

    /** @var integer|null */
    public ?int $parcelId = null;

    /** @var int[]|null All parcels returned by an accepted asynchronous label request. */
    public ?array $labelParcelIds = null;

    public ?int $statusId = null;

    public ?string $statusMessage = null;

    public ?ParcelStatus $parcelStatus = null;

    /** @var string|null */
    public ?string $carrier = null;

    /** @var string|null */
    public ?string $trackingNumber = null;

    /** @var string|null */
    public ?string $trackingUrl = null;

    /** @var array|null */
    public ?array $servicePoint = [];

    /** @var array|string|null */
    public array|string|null $lastError = null;

    /** @var integer|null */
    public ?int $lastWebhookTimestamp = null;

    public DateTime $dateCreated;

    public DateTime $dateUpdated;

    public string $uid;

    private ?Order $_order = null;


    public function __construct($config = [])
    {
        parent::__construct($config);

        if ($this->statusId) {
            $this->parcelStatus = ParcelStatus::tryFrom($this->statusId);
        }
    }

    /**
     * @inheritdoc
     */
    public function rules(): array
    {
        return [
            [['orderId'], 'required'],
            [['trackingUrl'], 'filter', 'filter' => fn($value) => self::sanitizeUrl($value)]
        ];
    }

    /**
     * Returns the given URL only if it is an absolute http(s) URL with a host and without
     * whitespace or control characters; otherwise returns null.
     *
     * @param mixed $url
     * @return string|null
     */
    public static function sanitizeUrl(mixed $url): ?string
    {
        if (!is_string($url)) {
            return null;
        }

        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x20\x7f-\x9f\\\\<>"\'`]/u', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    /**
     * Returns the tracking URL if it is safe to be used as a link target, otherwise null.
     *
     * @return string|null
     */
    public function getSafeTrackingUrl(): ?string
    {
        return self::sanitizeUrl($this->trackingUrl);
    }

    /**
     * @return Order|null
     * @throws InvalidConfigException
     */
    public function getOrder(): ?Order
    {
        if (!$this->_order instanceof Order) {
            $this->_order = CommercePlugin::getInstance()->getOrders()->getOrderById($this->orderId);
        }

        return $this->_order;
    }

    /**
     * @return mixed|null
     * @throws \Exception
     */
    public function getServicePointId(): mixed
    {
        if (!$this->servicePoint) {
            return null;
        }

        return ArrayHelper::getValue($this->servicePoint, 'id');
    }

    /**
     * @return int|null
     */
    public function isPushed(): ?int
    {
        return $this->parcelId ?? null;
    }

    /**
     * @return bool
     */
    public function isLabelCreated(): bool
    {
        return $this->parcelId && $this->parcelStatus !== ParcelStatus::NO_LABEL;
    }

    /**
     * A parcel reference is not proof of PDF availability, but must not trigger another announcement.
     * @return int[]
     */
    public function getLabelParcelIds(): array
    {
        return $this->labelParcelIds ?: ($this->parcelId ? [$this->parcelId] : []);
    }
}
