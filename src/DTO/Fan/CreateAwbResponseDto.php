<?php
/**
 * DTO for FAN Courier AWB creation response.
 */

namespace Bookurier\DTO\Fan;

class CreateAwbResponseDto
{
    /**
     * @var bool
     */
    private $success;

    /**
     * @var string
     */
    private $awbNumber;

    /**
     * @var string
     */
    private $message;

    /**
     * @var array<string, mixed>
     */
    private $rawResponse;

    /**
     * @param bool $success
     * @param string $awbNumber
     * @param string $message
     * @param array<string, mixed> $rawResponse
     */
    public function __construct($success, $awbNumber, $message, array $rawResponse = array())
    {
        $this->success = (bool) $success;
        $this->awbNumber = (string) $awbNumber;
        $this->message = (string) $message;
        $this->rawResponse = $rawResponse;
    }

    /**
     * @param array<string, mixed> $response
     *
     * @return self
     */
    public static function fromApiResponse(array $response)
    {
        $row = $response['response'][0] ?? array();
        if (!empty($row['errors'])) {
            return new self(false, '', 'FAN Courier: ' . json_encode($row['errors'], JSON_UNESCAPED_UNICODE), $response);
        }
        $awbNumber = trim((string) ($row['awbNumber'] ?? ''));
        $success = $awbNumber !== '' && count($response['response'] ?? array()) === 1;
        $message = $success ? '' : 'FAN Courier AWB number is missing or ambiguous.';

        return new self($success, $awbNumber, $message, $response);
    }

    /**
     * @return bool
     */
    public function isSuccess()
    {
        return $this->success;
    }

    /**
     * @return string
     */
    public function getAwbNumber()
    {
        return $this->awbNumber;
    }

    /**
     * @return string
     */
    public function getMessage()
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRawResponse()
    {
        return $this->rawResponse;
    }
}
