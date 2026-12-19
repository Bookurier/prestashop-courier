<?php

namespace Bookurier\DTO\Fan;

class CreateAwbRequestDto
{
    /** @var array<string, mixed> */
    private $data;

    public function __construct(array $data)
    {
        $company = (string) ($data['company'] ?? '');
        $name = (string) ($data['name'] ?? '');
        $this->data = array(
            'info' => array(
                'service' => (string) ($data['service'] ?? ''),
                'packages' => array('parcel' => 1, 'envelope' => 0),
                'weight' => (float) ($data['weight'] ?? 0),
                'cod' => (float) ($data['cod_amount'] ?? 0),
                'payment' => 'sender',
                'content' => 'Order #' . (int) ($data['order_id'] ?? 0),
                'dimensions' => array(
                    'length' => (float) ($data['dimensions']['length'] ?? 0),
                    'width' => (float) ($data['dimensions']['width'] ?? 0),
                    'height' => (float) ($data['dimensions']['height'] ?? 0),
                ),
            ),
            'recipient' => array(
                'name' => $company !== '' ? $company : $name,
                'contactPerson' => $name,
                'phone' => (string) ($data['phone'] ?? ''),
                'email' => (string) ($data['email'] ?? ''),
                'address' => array(
                    'county' => (string) ($data['county'] ?? ''),
                    'locality' => (string) ($data['locality'] ?? ''),
                    'street' => (string) ($data['street'] ?? ''),
                    'zipCode' => (string) ($data['postcode'] ?? ''),
                ),
            ),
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
