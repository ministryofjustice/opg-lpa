<?php

namespace Application\Model\Service\ProcessingStatus;

use Application\Model\Service\AbstractService;
use Aws\Credentials\CredentialsInterface;
use Aws\Signature\SignatureV4;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Uri;
use Http\Client\Exception as HttpException;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\HS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\Logging\LoggerTrait;
use RuntimeException;
use Throwable;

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

    private string $lpaStatusesUrl;
    private string $sessionData;
    private string $secretKey;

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

        $this->processingStatusServiceUri = rtrim($config['processing-status']['endpoint'], '/');
        $this->processingStatusServiceUri .= '/lpa-online-tool/lpas/';

        $this->lpaStatusesUrl = $config['sirius']['lpaStatusesUrl'];
        $this->sessionData = $config['sirius']['sessionData'];
        $this->secretKey = $config['sirius']['secretKey'];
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
        // build request loop
        $requests = [];
        $siriusResponseArray = [];

        foreach ($ids as $id) {
            $prefixedId = $id;

            if (is_numeric($id)) {
                $prefixedId = 'A' . sprintf("%011d", $id);
            }

            $url = new Uri($this->processingStatusServiceUri . $prefixedId);

            $requests[$id] = new Request('GET', $url, $this->buildHeaders());
            $requests[$id] = $this->awsSignature->signRequest($requests[$id], $this->credentials);
        }

        // build pool
        $results = [];

        $pool = new Pool($this->httpClient, $requests, [
            'concurrency' => 50,
            'options' => [
                'http_errors' => false,
            ],
            'fulfilled' => function ($response, $id) use (&$results) {
                // Each successful response
                $this->getLogger()->debug('We have a get status', [
                    'id' => $id
                ]);
                $results[$id] = $response;
            },
            'rejected' => function ($reason, $id) {
                $this->getLogger()->warning('Failed to get status for LPA application', [
                    'id' => $id ,
                    'reason' => $reason
                ]);
            },
        ]);

        // Initiate transfers and create a promise
        $promise = $pool->promise();

        // Force the pool of requests to complete
        $promise->wait();

        // Handle all request response now
        $failedStatuses = [];

        foreach ($results as $lpaId => $result) {
            $statusCode = $result->getStatusCode();

            switch ($statusCode) {
                case 200:
                    $responseBodyString = $result->getBody()->getContents();
                    $response = $this->handleResponseString($responseBodyString);
                    $siriusResponseArray[$lpaId] = [
                        'deleted'   => false,
                        'response'  => $response
                    ];
                    break;

                case 404:
                    // A 404 represents that details for the passed ID could not be found
                    $siriusResponseArray[$lpaId] = [
                        'deleted'   => false,
                        'response'  => null
                    ];
                    break;

                case 410:
                    // A 410 represents the LPA has recently been deleted from Sirius
                    $siriusResponseArray[$lpaId] = [
                        'deleted'   => true,
                        'response'  => null
                    ];
                    break;

                case 500:
                case 503:
                default:
                    $failedStatuses[] = $statusCode;

                    $siriusResponseArray[$lpaId] = [
                        'deleted'   => false,
                        'response'  => null
                    ];
                    break;
            }
        }

        if (count($failedStatuses) > 0) {
            $this->getLogger()->error('Bad response from Sirius Gateway', [
                'failed_count'  => count($failedStatuses),
                'request_count' => count($results),
                'statuses'     => array_count_values($failedStatuses),
            ]);
        }

        try {
            $newResult = $this->getSiriusStatuses($ids);

            $this->getLogger()->info('Compare', [
                'new' => $newResult,
                'old' => $siriusResponseArray,
            ]);
        } catch (Throwable $e) {
            $this->getLogger()->warning('Could not do the new way', [
                'exception' => $e,
            ]);
        }

        return $siriusResponseArray;
    }

    /**
     * The new way...
     *
     * @param string[] $ids
     * @return mixed
     */
    public function getSiriusStatuses(array $ids): mixed
    {
        $jwk = (new JWKFactory())->createFromSecret($this->secretKey, ['alg' => 'HS256']);

        $claims = [
            'session-data' => $this->sessionData,
            'iat' => time(),
            'exp' => time() + 60,
        ];

        $jws = (new JWSBuilder(new AlgorithmManager([new HS256()])))
            ->create()
            ->withPayload(json_encode($claims, JSON_THROW_ON_ERROR))
            ->addSignature($jwk, ['alg' => 'HS256'])
            ->build();

        $headers = [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . (new CompactSerializer())->serialize($jws, 0),
        ];

        $request = new Request('POST', $this->lpaStatusesUrl, $headers, json_encode([
            'lpa-online-tool-ids' => array_map(static fn ($id) => is_numeric($id) ? 'A' . sprintf('%011d', $id) : $id, $ids),
        ]));

        $response = $this->httpClient->send($request);
        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('TODO: handle failure by using the DB statuses?');
        }

        $responseBody = json_decode($response->getBody()->getContents(), true);

        $this->getLogger()->error('Got response from new of', ['body' => $responseBody]);

        $results = [];
        foreach ($responseBody as $lpa) {
            $id = substr($lpa['onlineLpaId'], 1); // remove the A prefix

            if (($lpa['deleted'] ?? false)) {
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
     * Generates the standard set of HTTP headers expected by the API.
     *
     * @return array
     */
    private function buildHeaders()
    {
        return [
            'Accept' => 'application/json',
            'Accept-Language' => 'en'
        ];
    }

    /**
     * @return (mixed|null|string|true)[]|null
     *
     * @psalm-return array{registrationDate?: mixed, receiptDate?: mixed, rejectedDate?: mixed, invalidDate?: mixed, withdrawnDate?: mixed, dispatchDate?: mixed|null, returnUnpaid?: true, status?: 'Checking'|'Processed'|'Received'}|null
     */
    private function handleResponseString(string $responseBodyString): array|null
    {
        $responseBody = json_decode($responseBodyString, true);

        // Bad JSON from the server, or JSON which doesn't result in an array
        if (is_null($responseBody) || !is_array($responseBody)) {
            return null;
        }

        return $this->handleResponse($responseBody);
    }

    /**
     * @return (mixed|null|string|true)[]|null
     *
     * @psalm-return array{registrationDate?: mixed, receiptDate?: mixed, rejectedDate?: mixed, invalidDate?: mixed, withdrawnDate?: mixed, dispatchDate?: mixed|null, returnUnpaid?: true, status?: 'Checking'|'Processed'|'Received'}|null
     */
    private function handleResponse(array $responseBody): array|null
    {
        $return = [];

        if (isset($responseBody['registrationDate'])) {
            $return['registrationDate'] = $responseBody['registrationDate'];
        }
        if (isset($responseBody['receiptDate'])) {
            $return['receiptDate'] = $responseBody['receiptDate'];
        }
        if (isset($responseBody['rejectedDate'])) {
            $return['rejectedDate'] = $responseBody['rejectedDate'];
        }
        if (isset($responseBody['invalidDate'])) {
            $return['invalidDate'] = $responseBody['invalidDate'];
        }
        if (isset($responseBody['withdrawnDate'])) {
            $return['withdrawnDate'] = $responseBody['withdrawnDate'];
        }
        if (isset($responseBody['dispatchDate'])) {
            $return['dispatchDate'] = $responseBody['dispatchDate'];
        }
        if (isset($responseBody['status']) && !isset(self::SIRIUS_STATUS_TO_LPA[$responseBody['status']])) {
            // Leave the status out so the caller falls back to the one stored in the db
            $this->getLogger()->warning('Unknown processing status from Sirius', [
                'sirius_status' => $responseBody['status'],
            ]);
        } elseif (isset($responseBody['status'])) {
            $status = self::SIRIUS_STATUS_TO_LPA[$responseBody['status']];

            // We change the status manually to "checking" if the LPA
            // is registered but has no dispatch date set yet; the logic
            // in our front end assumes a "processed" LPA will have a dispatch,
            // rejected, invalid or withdrawn date (registration date is now
            // ignored), so we shouldn't treat a registered LPA without one
            // of these dates as "processed"
            if (!isset($responseBody['dispatchDate']) && $responseBody['status'] === 'Registered') {
                $status = Lpa::SIRIUS_PROCESSING_STATUS_CHECKING;
            }

            // We manually change status to "Processed" if it is "Returned",
            // as service-front wants "Processed" rather than "Returned" (LPAL-92)
            if ($status === Lpa::SIRIUS_PROCESSING_STATUS_RETURNED) {
                $status = 'Processed';
            }

            // We set a returnUnpaid as this is required to differentiate from returned
            if ($responseBody['status'] === 'Return - unpaid') {
                // statusDate should always be set, but put a guard on it so we can
                // always have a dispatchDate set to null for the worst case
                $return['dispatchDate'] = null;
                if (isset($responseBody['statusDate'])) {
                    $return['dispatchDate'] = $responseBody['statusDate'];
                }

                $return['returnUnpaid'] = true;
            }

            $return['status'] = $status;
        }

        return $return;
    }
}
