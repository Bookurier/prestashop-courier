<?php

namespace Bookurier\Awb\Generator;

abstract class AwbGenerator
{
    protected $module;

    public function __construct($module)
    {
        $this->module = $module;
    }

    /**
     * @return array courier, awb_code, locker_id, request_payload, response_payload
     * @throws \Bookurier\Awb\AwbGenerationException
     */
    abstract public function generate($order, $lockerId = 0);

    protected function resolvePhone(\Address $deliveryAddress, $order)
    {
        $phone = trim((string) ($deliveryAddress->phone_mobile ?: $deliveryAddress->phone));
        if ($phone !== '') {
            return $phone;
        }

        if ((int) $order->id_address_invoice <= 0 || (int) $order->id_address_invoice === (int) $order->id_address_delivery) {
            return '';
        }

        $invoiceAddress = new \Address((int) $order->id_address_invoice);
        if (!\Validate::isLoadedObject($invoiceAddress)) {
            return '';
        }

        return trim((string) ($invoiceAddress->phone_mobile ?: $invoiceAddress->phone));
    }

    protected function resolveOrderWeight($order)
    {
        if (method_exists($order, 'getTotalWeight')) {
            $weight = (float) $order->getTotalWeight();
            if ($weight > 0) {
                return $weight;
            }
        }

        $rows = \Db::getInstance()->executeS(
            'SELECT product_weight, product_quantity FROM `' . _DB_PREFIX_ . 'order_detail` WHERE id_order = ' . (int) $order->id
        );

        $weight = 0.0;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $weight += (float) ($row['product_weight'] ?? 0.0) * (int) ($row['product_quantity'] ?? 1);
            }
        }

        return $weight > 0 ? $weight : 1.0;
    }

    protected function isCodOrder($order)
    {
        $module = strtolower(trim((string) $order->module));

        return in_array($module, array('ps_cashondelivery', 'cashondelivery', 'cod', 'ramburs'), true);
    }
}
