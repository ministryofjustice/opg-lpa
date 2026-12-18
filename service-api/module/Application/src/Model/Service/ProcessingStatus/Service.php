<?php

namespace Application\Model\Service\ProcessingStatus;

use Application\Model\Service\AbstractService;
use Aws\Credentials\CredentialsInterface;
use Aws\Signature\SignatureV4;
use GuzzleHttp\Psr7\Request;
use Http\Client\Exception as HttpException;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\Logging\LoggerTrait;
use GuzzleHttp\Client as HttpClient;
use RuntimeException;

class Service extends AbstractService
{
    use LoggerTrait;

    private const SIRIUS_STATUS_TO_LPA = [
        'Pending' => Lpa::SIRIUS_PROCESSING_STATUS_RECEIVED,
        'Payment Pending' => Lpa::SIRIUS_PROCESSING_STATUS_RECEIVED,
        'Perfect' => Lpa::SIRIUS_PROCESSING_STATUS_CHECKING,
        'Imperfect' => Lpa::SIRIUS_PROCESSING_STATUS_CHECKING,
        'Reduced Fees Pending' => Lpa::SIRIUS_PROCESSING_STATUS_CHECKING,
        'With COP' => Lpa::SIRIUS_PROCESSING_STATUS_CHECKING,
        'Suspended' => Lpa::SIRIUS_PROCESSING_STATUS_CHECKING,
        'Invalid' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED,
        'Rejected' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED,
        'Withdrawn' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED,
        'Registered' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED,
        'Cancelled' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED,
        'Revoked' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED,
        'Return - unpaid' => Lpa::SIRIUS_PROCESSING_STATUS_RETURNED
    ];

    /* @var $httpClient HttpClient */
    private $httpClient;

    /* @var $credentials CredentialsInterface */
    private $credentials;

    /* @var $processingStatusServiceUri string */
    private $processingStatusServiceUri;

    /* @var $awsSignature SignatureV4 */
    private $awsSignature;

    /**
     * @param HttpClient $httpClient
     * @return void
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setClient(HttpClient $httpClient): void
    {
        $this->httpClient = $httpClient;
    }

    /**
     * @param CredentialsInterface $credentials
     * @return void
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setCredentials(CredentialsInterface $credentials): void
    {
        $this->credentials = $credentials;
    }

    /**
     * @param array $config
     * @return void
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setConfig(array $config): void
    {
        if (!isset($config['processing-status']['endpoint'])) {
            throw new RuntimeException("Missing config: ['processing-status']['endpoint']");
        }

        $this->processingStatusServiceUri = $config['processing-status']['endpoint'] . 'lpa-online-tool/lpa-statuses';
    }

    /**
     * @param SignatureV4 $awsSignature
     * @return void
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setAwsSignatureV4(SignatureV4 $awsSignature): void
    {
        $this->awsSignature = $awsSignature;
    }

    /**
     * @param string[] $ids
     *
     * @return mixed
     *
     * @throws HttpException
     *
     * @psalm-param non-empty-list<string> $ids
     */
    public function getStatuses(array $ids)
    {
        $prefixedIds = array_map(static fn ($id) => is_numeric($id) ? 'A' . sprintf("%011d", $id) : $id, $ids);

        $request = new Request(
            'POST',
            $this->processingStatusServiceUri,
            [
                'Accept' => 'application/json',
                'Accept-Language' => 'en',
                'Content-Type' => 'application/json',
            ],
            json_encode(['lpa-online-tool-ids' => $prefixedIds, JSON_THROW_ON_ERROR]),
        );

        $request = $this->awsSignature->signRequest($request, $this->credentials);
        $response = $this->httpClient->send($request);
        $responseBody = $response->getBody()->getContents();

        if ($response->getStatusCode() !== 200) {
            $this->getLogger()->warning('get LPA statuses failed', ['statusCode' => $response->getStatusCode(), 'body' => $responseBody]);

            return array_reduce($ids, function ($a, $id) {
                $a[$id] = ['deleted' => false, 'response' => null];
                return $a;
            }, []);
        }

        $lpas = json_decode($responseBody, true);

        if (!is_array($lpas)) {
            $this->getLogger()->warning('get LPA statuses returned unexpected response', ['body' => $responseBody]);

            return array_reduce($ids, function ($a, $id) {
                $a[$id] = ['deleted' => false, 'response' => null];
                return $a;
            }, []);
        }

        $results = [];
        foreach ($lpas as $lpa) {
            $id = substr($lpa['onlineLpaId'], 1); // remove the A prefix

            if (($lpa['deleted'] ?? false) === true) {
                $results[$id] = [
                    'deleted' => true,
                    'response' => null,
                ];
            } else {
                $results[$id] = [
                    'deleted' => false,
                    'response' => $this->handleResponse($lpa),
                ];
            }
        }

        $missed = array_diff($ids, array_keys($results));
        foreach ($missed as $id) {
            $results[$id] = [
                'deleted' => false,
                'response' => null,
            ];
        }

        return $results;
    }

    /**
     * @param array{onlineLpaId: string, deleted?: bool, registrationDate?: string, receiptDate?: string, rejectedDate?: string, invalidDate?: string, withdrawnDate?: string, dispatchDate?: string, status?: string, statusDate?: string} $lpa
     * @return array{registrationDate?: string, receiptDate?: string, rejectedDate?: string, invalidDate?: string, withdrawnDate?: string, dispatchDate?: string|null, returnUnpaid?: true, status?: 'Checking'|'Processed'|'Received'}
     */
    private function handleResponse(array $lpa): array
    {
        $return = [];

        if (isset($lpa['registrationDate'])) {
            $return['registrationDate'] = $lpa['registrationDate'];
        }
        if (isset($lpa['receiptDate'])) {
            $return['receiptDate'] = $lpa['receiptDate'];
        }
        if (isset($lpa['rejectedDate'])) {
            $return['rejectedDate'] = $lpa['rejectedDate'];
        }
        if (isset($lpa['invalidDate'])) {
            $return['invalidDate'] = $lpa['invalidDate'];
        }
        if (isset($lpa['withdrawnDate'])) {
            $return['withdrawnDate'] = $lpa['withdrawnDate'];
        }
        if (isset($lpa['dispatchDate'])) {
            $return['dispatchDate'] = $lpa['dispatchDate'];
        }
        if (isset($lpa['status']) && !isset(self::SIRIUS_STATUS_TO_LPA[$lpa['status']])) {
            // Leave the status out so the caller falls back to the one stored in the db
            $this->getLogger()->warning('Unknown processing status from Sirius', [
                'sirius_status' => $lpa['status'],
            ]);
        } elseif (isset($lpa['status'])) {
            $status = self::SIRIUS_STATUS_TO_LPA[$lpa['status']];

            // We change the status manually to "checking" if the LPA
            // is registered but has no dispatch date set yet; the logic
            // in our front end assumes a "processed" LPA will have a dispatch,
            // rejected, invalid or withdrawn date (registration date is now
            // ignored), so we shouldn't treat a registered LPA without one
            // of these dates as "processed"
            if (!isset($lpa['dispatchDate']) && $lpa['status'] === 'Registered') {
                $status = Lpa::SIRIUS_PROCESSING_STATUS_CHECKING;
            }

            // We manually change status to "Processed" if it is "Returned",
            // as service-front wants "Processed" rather than "Returned" (LPAL-92)
            if ($status === Lpa::SIRIUS_PROCESSING_STATUS_RETURNED) {
                $status = 'Processed';
            }

            // We set a returnUnpaid as this is required to differentiate from returned
            if ($lpa['status'] === 'Return - unpaid') {
                // statusDate should always be set, but put a guard on it so we can
                // always have a dispatchDate set to null for the worst case
                $return['dispatchDate'] = null;
                if (isset($lpa['statusDate'])) {
                    $return['dispatchDate'] = $lpa['statusDate'];
                }

                $return['returnUnpaid'] = true;
            }

            $return['status'] = $status;
        }

        return $return;
    }
}
