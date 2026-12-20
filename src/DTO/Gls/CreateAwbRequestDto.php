<?php

namespace Bookurier\DTO\Gls;

class CreateAwbRequestDto
{
    private $parcel;

    public function __construct(array $data)
    {
        $reference = 'PS-' . (int) ($data['shop_id'] ?? 0) . '-' . (int) ($data['order_id'] ?? 0);
        $codAmount = round((float) ($data['cod_amount'] ?? 0), 2);
        $this->parcel = array(
            'ClientNumber' => (int) ($data['client_number'] ?? 0),
            'ClientReference' => $reference,
            'Count' => 1,
            'Content' => 'Order ' . (string) ($data['order_reference'] ?? ''),
            'CODAmount' => $codAmount,
            'CODCurrency' => 'RON',
            'CODReference' => $codAmount > 0 ? $reference : '',
            'PickupDate' => '/Date(' . (string) (time() * 1000) . ')/',
            'PickupAddress' => $this->mapAddress($data['pickup_address'] ?? array()),
            'DeliveryAddress' => $this->mapAddress($data['delivery_address'] ?? array()),
            'ServiceList' => array(),
        );
    }

    private function mapAddress(array $address)
    {
        return array(
            'Name' => (string) ($address['name'] ?? ''),
            'ContactName' => (string) ($address['contact_name'] ?? $address['name'] ?? ''),
            'Street' => (string) ($address['street'] ?? ''),
            'HouseNumberInfo' => (string) ($address['address_extra'] ?? ''),
            'City' => (string) ($address['city'] ?? ''),
            'ZipCode' => (string) ($address['postcode'] ?? ''),
            'CountryIsoCode' => 'RO',
            'ContactPhone' => (string) ($address['phone'] ?? ''),
            'ContactEmail' => (string) ($address['email'] ?? ''),
        );
    }

    public function toApiArray()
    {
        return array(
            'ParcelList' => array($this->parcel),
            'WebshopEngine' => 'PrestaShop',
            'PrintPosition' => 1,
            'ShowPrintDialog' => false,
            'TypeOfPrinter' => 'A4_2x2',
        );
    }
}
