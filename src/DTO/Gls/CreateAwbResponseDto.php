<?php

namespace Bookurier\DTO\Gls;

class CreateAwbResponseDto
{
    private $response;

    public static function fromApiResponse(array $response)
    {
        $instance = new self();
        // Store the PDF compactly, rather than a JSON array containing every byte.
        $bytes = $response['Labels'] ?? array();
        $pdf = '';
        if (is_array($bytes)) {
            foreach ($bytes as $byte) {
                if (!is_int($byte) || $byte < 0 || $byte > 255) {
                    $pdf = '';
                    break;
                }
                $pdf .= chr($byte);
            }
        }
        unset($response['Labels']);
        $response['label_pdf_base64'] = strpos($pdf, '%PDF-') === 0 ? base64_encode($pdf) : '';
        $instance->response = $response;

        return $instance;
    }

    public function isSuccess()
    {
        $rows = $this->response['PrintLabelsInfoList'] ?? array();
        return is_array($rows) && count($rows) === 1
            && (int) ($rows[0]['ParcelId'] ?? 0) > 0
            && preg_match('/^[1-9][0-9]*$/', $this->getAwbNumber()) === 1;
    }

    public function getAwbNumber()
    {
        return (string) ($this->response['PrintLabelsInfoList'][0]['ParcelNumber'] ?? '');
    }

    public function isValidationFailure()
    {
        // MyGLS Appendix A: input validation/authentication failures, never label/number allocation failures.
        $errors = $this->response['PrintLabelsErrorList'] ?? array();
        if (!is_array($errors) || !$errors || !empty($this->response['PrintLabelsInfoList'])) {
            return false;
        }
        foreach ($errors as $error) {
            if (!is_array($error) || !isset($error['ErrorCode']) || !is_scalar($error['ErrorCode'])) {
                return false;
            }
            if (!in_array((string) ($error['ErrorCode'] ?? ''), array('1', '7', '8', '11', '12', '13', '14', '23', '27', '28', '29', '30', '32', '33', '34', '43', '44', '48'), true)) {
                return false;
            }
        }
        return true;
    }

    public function getMessage()
    {
        $messages = array();
        foreach (($this->response['PrintLabelsErrorList'] ?? array()) as $error) {
            $messages[] = (string) ($error['ErrorCode'] ?? '') . ': ' . (string) ($error['ErrorDescription'] ?? 'Unknown error');
        }
        return $messages ? 'GLS: ' . implode('; ', $messages) : 'GLS parcel number is missing or ambiguous. Check MyGLS before retrying.';
    }

    public function getRawResponse()
    {
        return $this->response;
    }

    public static function getStoredPdf(array $response)
    {
        $pdf = base64_decode((string) ($response['label_pdf_base64'] ?? ''), true);
        if ($pdf === false || strpos($pdf, '%PDF-') !== 0) {
            throw new \RuntimeException('GLS label PDF is unavailable. Retrieve the existing label from MyGLS.');
        }
        return $pdf;
    }
}
