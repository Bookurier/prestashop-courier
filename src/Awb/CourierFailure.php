<?php

namespace Bookurier\Awb;

class CourierFailure extends \Bookurier\Exception\ApiException
{
    private $outcome;

    public function __construct($message, $outcome, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->outcome = $outcome;
    }

    public static function outcome(\Throwable $exception)
    {
        do {
            if ($exception instanceof self) {
                return $exception->outcome;
            }
            $exception = $exception->getPrevious();
        } while ($exception);
        return 'error';
    }
}
