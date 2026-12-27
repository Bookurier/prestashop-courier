<?php

namespace Bookurier\DTO\Dragon;

class CreateAwbRequestDto
{
    private $payload;

    public function __construct(array $data)
    {
        $this->payload = array(
            'shipmentType' => 'parcel',
            'weight' => max(1.0, (float) $data['weight']),
            'pieces' => 1,
            'recipientName' => $data['company'] !== '' ? $data['company'] : $data['name'],
            'recipientAddress' => $data['street'],
            'recipientCounty' => $data['county'],
            'recipientCity' => $data['locality'],
            'notes' => 'Order #' . (int) $data['order_id'],
        );
        foreach (array('name' => 'recipientContact', 'phone' => 'recipientPhone', 'email' => 'recipientEmail', 'postcode' => 'recipientPostalCode') as $key => $field) {
            if ($data[$key] !== '') {
                $this->payload[$field] = $data[$key];
            }
        }
        if ($data['branch_id'] > 0) {
            $this->payload['pcId'] = (int) $data['branch_id'];
        }
        if ($data['cod_amount'] > 0) {
            $this->payload['codAmount'] = round((float) $data['cod_amount'], 2);
            $this->payload['codPaymentType'] = $data['cod_payment_type'];
        }
    }

    public function toApiArray()
    {
        return $this->payload;
    }
}
