<?php

namespace App\Services\Hr\Devices;

use Illuminate\Support\Str;

trait HikvisionEnrollment
{
    public function uploadFace(string $externalId, string $jpeg): void
    {
        $this->enrollmentEmployee($externalId);
        $image = @getimagesizefromstring($jpeg);
        if (strlen($jpeg) > 2_097_152 || ($image['mime'] ?? null) !== 'image/jpeg') {
            throw new DeviceException('Select a valid JPEG image up to 2 MB.');
        }

        [$body] = $this->transport->request('PUT', self::FACE.'FDSetUp?format=json', [
            'multipart' => [
                [
                    'name' => 'FaceDataRecord',
                    'contents' => json_encode(['faceLibType' => 'blackFD', 'FDID' => '1', 'FPID' => $externalId], JSON_THROW_ON_ERROR),
                    'headers' => ['Content-Type' => 'application/json'],
                ],
                [
                    'name' => 'FaceImage',
                    'contents' => $jpeg,
                    'filename' => 'face.jpg',
                    'headers' => ['Content-Type' => 'image/jpeg'],
                ],
            ],
        ]);
        $this->assertWriteSuccess($body);

        if (($this->enrollmentStatus($externalId)['face'] ?? 0) < 1) {
            throw new DeviceException('The terminal did not verify the employee face enrollment.');
        }
    }

    public function captureFace(string $externalId): void
    {
        $this->enrollmentEmployee($externalId);
        $request = '<CaptureFaceDataCond version="2.0" xmlns="'.self::XML_NAMESPACE.'">'
            .'<captureInfrared>false</captureInfrared><dataType>binary</dataType><readerID>1</readerID></CaptureFaceDataCond>';
        [$body, $type] = $this->captureXml('CaptureFaceData', $request);
        foreach ($this->captureParts($body, $type) as [$partType, $data]) {
            if (str_contains($partType, 'image/jpeg')) {
                $this->uploadFace($externalId, $data);

                return;
            }
        }

        throw new DeviceException('The terminal did not return a face image. Enroll the face at the terminal if remote capture is unavailable.');
    }

    public function captureFingerprint(string $externalId, int $fingerId = 1): void
    {
        $this->enrollmentEmployee($externalId);
        if ($fingerId < 1 || $fingerId > 10) {
            throw new DeviceException('Choose a finger number from 1 to 10.');
        }

        $request = '<CaptureFingerPrintCond version="2.0" xmlns="'.self::XML_NAMESPACE.'">'
            .'<fingerNo>'.$fingerId.'</fingerNo></CaptureFingerPrintCond>';
        [$body, $type] = $this->captureXml('CaptureFingerPrint', $request);
        $template = null;
        foreach ($this->captureParts($body, $type) as [$partType, $part]) {
            if (str_contains($partType, 'xml') || str_starts_with(ltrim($part), '<')) {
                $capture = HikvisionEvents::xml($part);
                if ($capture->getName() === 'CaptureFingerPrint' && (int) $capture->fingerNo === $fingerId) {
                    $template = (string) $capture->fingerData;
                }
            }
        }
        if (! is_string($template) || $template === '' || strlen($template) > 65_536
            || base64_decode($template, true) === false) {
            throw new DeviceException('The terminal did not return a fingerprint. Enroll the fingerprint at the terminal if remote capture is unavailable.');
        }

        $registered = $this->json('POST', self::ACCESS.'FingerPrint/SetUp', ['FingerPrintCfg' => [
            'employeeNo' => $externalId,
            'enableCardReader' => [1],
            'fingerPrintID' => $fingerId,
            'fingerType' => 'normalFP',
            'fingerData' => $template,
            'checkEmployeeNo' => true,
        ]]);
        $status = $registered['FingerPrintStatus'] ?? $registered;
        $accepted = ($status['employeeNo'] ?? null) === $externalId && (int) ($status['fingerPrintID'] ?? 0) === $fingerId;
        foreach ($status['StatusList'] ?? [] as $reader) {
            $accepted = $accepted || ((int) ($reader['id'] ?? 0) === 1 && (int) ($reader['cardReaderRecvStatus'] ?? 0) === 1);
        }

        unset($template, $body, $part, $capture);
        if (! $accepted || ! $this->fingerprintExists($externalId, $fingerId)) {
            throw new DeviceException('The terminal did not verify the fingerprint for the requested employee and finger.');
        }
    }

    public function enrollCard(string $externalId, string $cardNo): void
    {
        $this->enrollmentEmployee($externalId);
        if (! preg_match('/^[A-Za-z0-9]{1,32}$/D', $cardNo)) {
            throw new DeviceException('The card number is invalid.');
        }

        $currentOwner = $this->cardOwner($cardNo);
        if ($currentOwner !== null && $currentOwner !== $externalId) {
            throw new DeviceException('This card is assigned to another employee at the terminal.');
        }
        if ($currentOwner === null) {
            $this->writeJson('POST', self::ACCESS.'CardInfo/Record', ['CardInfo' => [
                'employeeNo' => $externalId,
                'cardNo' => $cardNo,
                'cardType' => 'normalCard',
            ]]);
        }

        if ($this->cardOwner($cardNo) !== $externalId) {
            throw new DeviceException('The terminal did not verify the card for the requested employee.');
        }
    }

    public function captureCard(string $externalId): void
    {
        $this->enrollmentEmployee($externalId);
        try {
            $response = $this->json('GET', self::ACCESS.'CaptureCardInfo?readerID=1', timeout: 30);
        } catch (DeviceException $exception) {
            if (! in_array($exception->getCode(), [400, 404, 405], true)) {
                throw $exception;
            }

            try {
                $response = $this->json('GET', self::ACCESS.'CaptureCardInfo', timeout: 30);
            } catch (DeviceException $fallback) {
                if (! in_array($fallback->getCode(), [400, 404, 405], true)) {
                    throw $fallback;
                }

                throw new DeviceException('Remote card capture failed on this terminal. Enter the card number or enroll the card at the terminal. '.$fallback->getMessage());
            }
        }
        $card = $response['CaptureCardInfo'] ?? $response['CardInfo'] ?? $response;
        $number = $card['cardNo'] ?? null;
        if (! is_string($number) && ! is_int($number)) {
            throw new DeviceException('The terminal did not read a card. Enter its number or enroll the card at the terminal.');
        }

        $this->enrollCard($externalId, (string) $number);
    }

    public function enrollmentStatus(string $externalId): array
    {
        return $this->enrollmentEmployee($externalId)['enrollment'];
    }

    private function cardOwner(string $number): ?string
    {
        $response = $this->json('POST', self::ACCESS.'CardInfo/Search', ['CardInfoSearchCond' => [
            'searchID' => str_replace('-', '', (string) Str::uuid()),
            'searchResultPosition' => 0,
            'maxResults' => 1,
            'CardNoList' => [['cardNo' => $number]],
        ]])['CardInfoSearch'] ?? null;

        $rows = $this->pageRows($response, 'CardInfo');
        $card = $rows[0] ?? null;
        if ($card !== null && ((string) ($card['cardNo'] ?? '') !== $number || ! isset($card['employeeNo']))) {
            throw new DeviceException('The terminal returned a card outside the requested identity.');
        }

        return $card === null ? null : (string) $card['employeeNo'];
    }

    private function fingerprintExists(string $externalId, int $fingerId): bool
    {
        $query = $this->json('POST', self::ACCESS.'FingerPrintUpload', ['FingerPrintCond' => [
            'searchID' => str_replace('-', '', (string) Str::uuid()),
            'employeeNo' => $externalId,
            'cardReaderNo' => 1,
            'fingerPrintID' => $fingerId,
        ]]);

        $info = $query['FingerPrintInfo'] ?? [];
        if (($info['status'] ?? null) !== 'OK') {
            return false;
        }

        foreach ($info['FingerPrintList'] ?? [] as $finger) {
            if ((int) ($finger['fingerPrintID'] ?? 0) === $fingerId
                && (int) ($finger['cardReaderNo'] ?? 0) === 1
                && ($finger['employeeNo'] ?? $externalId) === $externalId) {
                return true;
            }
        }

        return false;
    }

    private function captureXml(string $operation, string $document): array
    {
        return $this->transport->request('POST', self::ACCESS.$operation, [
            'body' => $document,
            'headers' => ['Content-Type' => 'application/xml'],
        ], 35);
    }

    private function captureParts(string $body, string $type): iterable
    {
        if (preg_match('/\bboundary\s*=\s*"?([A-Za-z0-9_.=+-]{1,100})/i', $type, $boundary)) {
            $decoder = new MultipartDecoder($boundary[1]);
            yield from $decoder->feed($body, true);

            return;
        }

        yield [strtolower($type), $body];
    }

    private function enrollmentEmployee(string $externalId): array
    {
        $this->assertWritableEmployee($externalId);
        $employee = $this->findUser($externalId);
        if ($employee === null || $employee['protected']) {
            throw new DeviceException('The terminal employee is unavailable for enrollment.');
        }

        return $employee;
    }
}
