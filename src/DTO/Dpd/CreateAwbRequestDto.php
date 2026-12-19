<?php

namespace Bookurier\DTO\Dpd;

class CreateAwbRequestDto
{
    /** @var array<string, mixed> */
    private $data;

    public function __construct(array $data)
    {
        $company = (string) ($data['company'] ?? '');
        $name = (string) ($data['name'] ?? '');
        $recipient = array(
            'privatePerson' => $company === '',
            'clientName' => $company !== '' ? $company : $name,
            'phone1' => array('number' => (string) ($data['phone'] ?? '')),
            'email' => (string) ($data['email'] ?? ''),
            'address' => array(
                'countryId' => 642,
                'postCode' => (string) ($data['postcode'] ?? ''),
                'addressNote' => (string) ($data['street'] ?? ''),
                'siteId' => (int) ($data['site_id'] ?? 0),
            ),
        );
        if ($company !== '') {
            $recipient['contactName'] = $name;
        }
        $service = array('autoAdjustPickupDate' => true);
        if (!empty($data['cod'])) {
            $service['additionalServices'] = array('cod' => array(
                'amount' => (float) ($data['cod_amount'] ?? 0),
                'currencyCode' => 'RON',
                'includeShippingPrice' => false,
            ));
        }
        $service['serviceId'] = (int) ($data['service_id'] ?? 0);
        // Omitted sender uses the account's registered sender and pickup address.
        $this->data = array(
            'recipient' => $recipient,
            'service' => $service,
            'content' => array(
                'parcelsCount' => 1,
                'totalWeight' => (float) ($data['weight'] ?? 0),
                'contents' => 'Order #' . (int) ($data['order_id'] ?? 0),
                'package' => 'BOX',
            ),
            'payment' => array('courierServicePayer' => 'SENDER'),
            'ref1' => 'PS-' . (int) ($data['shop_id'] ?? 0) . '-' . (int) ($data['order_id'] ?? 0),
        );
    }

    public static function fromArray(array $data)
    {
        return new self($data);
    }

    public function toApiArray()
    {
        return $this->data;
    }
}
