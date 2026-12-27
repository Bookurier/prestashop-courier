<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;
use Bookurier\DTO\Sameday\CreateAwbRequestDto;

abstract class AbstractSamedayAwbGenerator extends AwbGenerator
{
    protected function sendAwb($client, array $payload, $lockerId, $requestPayload, &$responsePayload)
    {
        $response = $client->createAwb(CreateAwbRequestDto::fromArray($payload));
        // Keep the response available to the caller's existing error/retry handling.
        $responsePayload = (string) json_encode($response->getRawResponse());
        $awbCode = trim((string) $response->getAwbNumber());
        if (!$response->isSuccess() || $awbCode === '') {
            $message = 'SameDay AWB missing. message=' . (string) $response->getMessage();
            if ($lockerId > 0) {
                $message .= ' response=' . $responsePayload;
            }
            throw new AwbGenerationException($message, $requestPayload, $responsePayload, 0,
                new \Bookurier\Awb\CourierFailure('AWB response is incomplete. Check the courier before retrying.', 'uncertain'));
        }

        return array(
            'courier' => 'sameday',
            'awb_code' => $awbCode,
            'locker_id' => $lockerId,
            'request_payload' => $requestPayload,
            'response_payload' => $responsePayload,
        );
    }
}
