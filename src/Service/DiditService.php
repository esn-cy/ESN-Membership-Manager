<?php

namespace Drupal\esn_membership_manager\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Url;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Exception;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

class DiditService {

  protected MembershipSettings $membershipSettings;
  protected Connection $database;
  protected ClientInterface $httpClient;
  protected LoggerChannelInterface $logger;

  public function __construct(
    ConfigFactoryInterface $configFactory,
    Connection $database,
    ClientInterface $httpClient,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->membershipSettings = new MembershipSettings($configFactory);
    $this->database = $database;
    $this->httpClient = $httpClient;
    $this->logger = $loggerFactory->get('esn_membership_manager');
  }

  public function createVerificationSession(string $email): ?string {
    $apiKey = $this->membershipSettings->getDiditApiKey();
    $workflowID = $this->membershipSettings->getDiditWorkflowID();
    if (empty($apiKey) || empty($workflowID)) {
      $this->logger->error('Didit was not configured.');
      return NULL;
    }

    try {
      $response = $this->httpClient->request('POST', 'https://verification.didit.me/v3/session', [
        'headers' => [
          'Content-Type' => 'application/json',
          'x-api-key' => $apiKey,
        ],
        'body' => json_encode([
          'workflow_id' => $workflowID,
          'callback' => Url::fromRoute('esn_membership_manager.apply_verify_id', [], ['absolute' => TRUE])->toString(),
          'callback_method' => 'initiator',
        ]),
      ]);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Session creation failed. @error.', ['@error' => $e->getMessage()]);
      return NULL;
    }

    if ($response->getStatusCode() !== 201) {
      $this->logger->error('Failed to create session. Error code: @code.', ['@code' => $response->getStatusCode()]);
      return NULL;
    }

    $session = json_decode($response->getBody(), TRUE);

    try {
      $this->database->update('esn_membership_manager_in_progress_applications')
        ->fields([
          'didit_session_id' => $session['session_id'],
          'didit_session_token' => $session['session_token'],
          'didit_status' => $session['status'],
        ])
        ->condition('email', $email)
        ->execute();
    }
    catch (Exception $e) {
      $this->logger->error('Failed to save session. Error code: @error.', ['@error' => $e->getMessage()]);
      return NULL;
    }

    return $session['url'];
  }

  public function getSession(string $sessionID): ?array {
    try {
      $response = $this->httpClient->request('GET', "https://verification.didit.me/v3/session/$sessionID/decision", [
        'headers' => [
          'x-api-key' => $this->membershipSettings->getDiditApiKey(),
        ],
      ]);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Session retrieval failed. @error.', ['@error' => $e->getMessage()]);
      return NULL;
    }

    if ($response->getStatusCode() != 200) {
      return NULL;
    }

    return json_decode($response->getBody(), TRUE);
  }

  public function deleteSession(string $sessionID): bool {
    try {
      $response = $this->httpClient->request('DELETE', "https://verification.didit.me/v3/session/$sessionID/delete", [
        'headers' => [
          'x-api-key' => $this->membershipSettings->getDiditApiKey(),
        ],
      ]);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Session deletion failed. @error.', ['@error' => $e->getMessage()]);
      return FALSE;
    }

    if ($response->getStatusCode() != 204) {
      return FALSE;
    }

    return TRUE;
  }

  public function getPDF(string $sessionID): ?string {
    try {
      $response = $this->httpClient->request(
        'GET',
        "https://verification.didit.me/v3/session/$sessionID/generate-pdf",
        [
          'headers' => [
            'x-api-key' => $this->membershipSettings->getDiditApiKey(),
          ],
        ],
      );
    }
    catch (GuzzleException $e) {
      $this->logger->error('Session PDF generation failed. @error.', ['@error' => $e->getMessage()]);
      return NULL;
    }

    if ($response->getStatusCode() != 200) {
      return NULL;
    }

    return $response->getBody()->getContents();
  }

}
