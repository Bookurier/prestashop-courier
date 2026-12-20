<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Admin\Config\SamedayLockerRepository;

class AwbGeneratorFactory
{
    const DELIVERY_ADDRESS = 'address';
    const DELIVERY_LOCKER = 'locker';

    private static $addressGenerators = array(
        'bookurier' => array('label' => 'Bookurier', 'class' => BookurierAwbGenerator::class),
        'sameday' => array('label' => 'Sameday', 'class' => SamedayAwbGenerator::class),
        'dpd' => array('label' => 'DPD', 'class' => DpdAwbGenerator::class),
        'dragon' => array('label' => 'Dragon Star Curier', 'class' => DragonAwbGenerator::class),
        'gls' => array('label' => 'GLS', 'class' => GlsAwbGenerator::class),
        'fan' => array('label' => 'FAN Courier', 'class' => FanAwbGenerator::class),
    );

    private $module;
    private $lockerRepository;

    public function __construct($module, ?SamedayLockerRepository $lockerRepository = null)
    {
        $this->module = $module;
        $this->lockerRepository = $lockerRepository;
    }

    public static function availableAddressCouriers()
    {
        return array_map(function ($generator) {
            return $generator['label'];
        }, self::$addressGenerators);
    }

    public function create($courier, $deliveryType): AwbGenerator
    {
        if ($deliveryType === self::DELIVERY_ADDRESS && isset(self::$addressGenerators[$courier])) {
            $class = self::$addressGenerators[$courier]['class'];
            return new $class($this->module);
        }

        if ($deliveryType === self::DELIVERY_LOCKER && $courier === 'sameday') {
            return new SamedayLockerAwbGenerator($this->module, $this->lockerRepository);
        }

        throw new \RuntimeException('The selected courier is not available for this delivery type.');
    }
}
