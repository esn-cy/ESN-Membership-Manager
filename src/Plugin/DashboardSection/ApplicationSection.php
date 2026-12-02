<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Plugin\DashboardSection;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\esn_membership_manager\Attribute\DashboardSection;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase;
use Drupal\esn_membership_manager\Dashboard\InteractiveDashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\UI\BadgeVariant;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardBadge;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Object\Status;
use Drupal\esn_membership_manager\Service\FileService;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Drupal\esn_membership_manager\Utility\Nationalities;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Built-in dashboard section displaying and editing membership application details & documents.
 */
#[DashboardSection(
    id: 'application',
    label: new TranslatableMarkup('Application'),
    icon: 'assignment_ind',
    weight: 10,
)]
class ApplicationSection extends DashboardSectionPluginBase implements InteractiveDashboardSectionInterface
{
    /** Action identifier for saving edited personal details. */
    public const string ACTION_SAVE_PERSONAL = 'save_personal';

    /** Action identifier for saving edited mobility details. */
    public const string ACTION_SAVE_MOBILITY = 'save_mobility';

    /** Action identifier for saving a re-uploaded identity document. */
    public const string ACTION_UPLOAD_IDENTITY = 'upload_identity';

    /** Action identifier for saving a re-uploaded proof of status document. */
    public const string ACTION_UPLOAD_STATUS = 'upload_status';

    /** Action identifier for saving a re-uploaded ESNcard face photo. */
    public const string ACTION_UPLOAD_PHOTO = 'upload_photo';

    protected FileService $fileService;
    protected MessengerInterface $messenger;
    protected Nationalities $nationalities;

    /**
     * Constructs an ApplicationSection plugin instance.
     *
     * @param array<string, mixed> $configuration Plugin configuration array.
     * @param string $plugin_id The plugin ID.
     * @param mixed $plugin_definition The plugin implementation definition.
     */
    public function __construct(
        array                  $configuration, $plugin_id, $plugin_definition,
        ModuleHandlerInterface $moduleHandler,
        FileService            $fileService,
        MessengerInterface     $messenger,
    )
    {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
        $this->fileService = $fileService;
        $this->messenger = $messenger;
        $this->nationalities = new Nationalities($moduleHandler);
    }

    /**
     * {@inheritDoc}
     */
    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition,
    ): static
    {
        /** @var ModuleHandlerInterface $moduleHandler */
        $moduleHandler = $container->get('module_handler');

        /** @var FileService $fileService */
        $fileService = $container->get('esn_membership_manager.file_service');

        /** @var MessengerInterface $messenger */
        $messenger = $container->get('messenger');

        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $moduleHandler,
            $fileService,
            $messenger,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function isApplicable(ApplicationInterface $application): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function getNavItem(ApplicationInterface $application): ?DashboardNavItem
    {
        $base = parent::getNavItem($application);
        if ($base === null) {
            return null;
        }

        return new DashboardNavItem(
            label: $base->label,
            icon: $base->icon,
            hasAlert: $application->isRejected(),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getQuickActions(ApplicationInterface $application): array
    {
        if (
            $application->isApproved() &&
            !$application->isPaid() &&
            $application->getValue(ApplicationField::HasESNcard)
        ) {
            $paymentLink = $application->getValue(ApplicationField::PaymentLink);
            if (!empty($paymentLink)) {
                return [
                    new DashboardQuickAction(
                        label: $this->t('Pay for ESNcard'),
                        href: $paymentLink,
                        priority: 80,
                        icon: 'payments',
                        external: true,
                    ),
                ];
            }
        }

        if (!$application->getValue(ApplicationField::HasESNcard)) {
            return [
                new DashboardQuickAction(
                    label: $this->t('Get an ESN card'),
                    href: '#esncard',
                    priority: 60,
                    icon: 'credit_card',
                ),
            ];
        }

        return [];
    }

    /**
     * Analyses rejection reasons for an application so both Overview alerts and document rows stay in sync.
     *
     * @return array{
     *   rejected_documents: string[],
     *   alert_text: ?string,
     *   is_fixable: bool,
     * }
     */
    public static function analyzeRejection(ApplicationInterface $application): array
    {
        if (!$application->isRejected()) {
            return [
                'rejected_documents' => [],
                'alert_text' => null,
                'is_fixable' => false,
            ];
        }

        $reasons = $application->getRejectionReasons();
        $rejectedDocuments = [];
        $formattedReasons = [];
        $eligibilityIssues = [];
        $hasOther = false;

        if (!empty($reasons)) {
            foreach ($reasons as $reason) {
                if ($reason->category == 'Eligibility') {
                    $eligibilityIssues[] = $reason;
                    continue;
                }
                if (!empty($eligibilityIssues)) {
                    continue;
                }
                if ($reason->category == 'Other' && $reason->issue == 'Other') {
                    $hasOther = true;
                    continue;
                }
                if (in_array($reason->category, ['Status', 'Identity', 'Photo'], true)) {
                    $rejectedDocuments[] = $reason->category;
                    $reasonString = 'the uploaded ';
                    $reasonString .= match ($reason->category) {
                        'Status' => 'Proof of Status ',
                        'Identity' => 'Identity Document ',
                        'Photo' => 'Face Photo ',
                    };
                    $reasonString .= 'is ' . strtolower($reason->issue);
                    $formattedReasons[] = $reasonString;
                }
            }
        }

        if (!empty($eligibilityIssues)) {
            $isLocal = !empty(array_filter($eligibilityIssues, static fn($reason) => $reason->issue == 'Local'));
            if ($isLocal) {
                $alertText = 'Your application has been rejected as you are a local student.';
                $isFixable = false;
            } else {
                $alertText = 'Your application has been rejected as you do not match any eligible categories. Please update your Proof of Status if you think that this has been an error.';
                $isFixable = true;
            }
        } elseif (empty($reasons) || (count($reasons) === 1 && $hasOther)) {
            $alertText = 'Your application has been rejected. Please review your information and documents and resubmit your application.';
            $isFixable = true;
        } else {
            $alertText = 'Your application has been rejected as ' . implode(', ', $formattedReasons) . '. Please fix those issues to proceed with your application.';
            $isFixable = true;
        }

        return [
            'rejected_documents' => $rejectedDocuments,
            'alert_text' => $alertText,
            'is_fixable' => $isFixable,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function build(ApplicationInterface $application, FormStateInterface $form_state): DashboardSectionBuilder
    {
        $rejection = self::analyzeRejection($application);
        $rejectedDocuments = $rejection['rejected_documents'];
        $isRejectionFixable = $rejection['is_fixable'];

        $pendingDocuments = [];
        if ($application->isPending()) {
            foreach ($application->getPendingReasons() as $reason) {
                if (in_array($reason->category, ['Status', 'Identity', 'Photo'], true)) {
                    $pendingDocuments[] = $reason->category;
                }
            }
        }

        $section = $this->createSection($this->t('Application Details'));

        // 1. Personal Information panel.
        $isPendingID = in_array('Identity', $pendingDocuments, true) && $application->isPending();
        $isVerifiedID = (bool)($application->getValue(ApplicationField::HasVerifiedID) ?? false);
        $isApprovedID = !in_array('Identity', $rejectedDocuments, true);
        $form_state->set('is_approved_identity', $isApprovedID);

        $personalPanel = new DashboardPanel($this->t('Personal Information'));
        if (!$isApprovedID) {
            $personalPanel->headerEditToggle('edit-personal-submit', $this->t('Edit'));
        }

        $personalPanel->infoGrid([
            'name' => DashboardPanel::infoField($this->t('Name'), [
                '#type' => 'textfield',
                '#default_value' => $application->getValue(ApplicationField::Name),
                '#theme_wrappers' => [],
            ], readonly: true),
            'surname' => DashboardPanel::infoField($this->t('Surname'), [
                '#type' => 'textfield',
                '#default_value' => $application->getValue(ApplicationField::Surname),
                '#theme_wrappers' => [],
            ], readonly: true),
            'nationality' => DashboardPanel::infoField($this->t('Nationality'), [
                '#type' => 'select',
                '#options' => $this->nationalities->get(),
                '#default_value' => $application->getValue(ApplicationField::Nationality),
                '#theme_wrappers' => [],
            ], readonly: true),
            'date_of_birth' => DashboardPanel::infoField($this->t('Date of Birth'), [
                '#type' => 'date',
                '#default_value' => $application->getDateOfBirth()->format('Y-m-d'),
                '#theme_wrappers' => [],
            ], readonly: true),
        ]);

        $section->addHiddenAction(
            'submit_personal_info',
            $this->getID(),
            self::ACTION_SAVE_PERSONAL,
            'edit-personal-submit',
            $this->t('Save Personal Info'),
        );

        $idTrailing = $this->buildDocumentTrailing(
            application: $application,
            isPendingDoc: $isPendingID,
            isApprovedDoc: $isApprovedID,
            isVerified: $isVerifiedID,
            isRejectionFixable: $isRejectionFixable,
            isPhoto: false,
            trailingKey: $idTrailingKey,
        );

        if ($idTrailingKey === 'upload') {
            $section->addHiddenAction(
                'submit_identity_file',
                $this->getID(),
                self::ACTION_UPLOAD_IDENTITY,
                'edit-identity-upload-submit',
                $this->t('Save Identity File'),
            );
        }

        $personalPanel->documentRow(
            title: $this->t('Identity Document'),
            subtitle: $isVerifiedID
                ? $this->t('Identity Verified Online')
                : (($isApprovedID || $isPendingID) ? $this->t('Document Uploaded') : $this->t('Replacement Required')),
            icon: 'badge',
            trailing: $idTrailing,
            isError: !$isPendingID && !$isVerifiedID && !$isApprovedID,
            trailingKey: $idTrailingKey === 'upload' ? 'identity_upload' : $idTrailingKey,
        );

        $section->addPanel($personalPanel, 'personal_info');

        // 2. Mobility Information panel.
        $isPendingStatus = in_array('Status', $pendingDocuments, true) && $application->isPending();
        $isVerifiedStatus = (bool)($application->getValue(ApplicationField::HasVerifiedStatus) ?? false);
        $isApprovedStatus = !in_array('Status', $rejectedDocuments, true);
        $form_state->set('is_approved_status', $isApprovedStatus);

        $mobilityPanel = new DashboardPanel($this->t('Mobility Information'));
        if (!$isApprovedStatus) {
            $mobilityPanel->headerEditToggle('edit-mobility-submit', $this->t('Edit'));
        }

        $mobilityPanel->infoGrid([
            'mobility_status' => DashboardPanel::infoField($this->t('Mobility Status'), [
                '#type' => 'textfield',
                '#default_value' => $application->getValue(ApplicationField::MobilityStatus),
                '#theme_wrappers' => [],
            ], readonly: true),
            'host_institution' => DashboardPanel::infoField($this->t('Host Institution'), [
                '#type' => 'textfield',
                '#default_value' => $application->getValue(ApplicationField::HostInstitution),
                '#theme_wrappers' => [],
            ], readonly: true),
        ]);

        $section->addHiddenAction(
            'submit_mobility_info',
            $this->getID(),
            self::ACTION_SAVE_MOBILITY,
            'edit-mobility-submit',
            $this->t('Save Mobility Info'),
        );

        $statusTrailing = $this->buildDocumentTrailing(
            application: $application,
            isPendingDoc: $isPendingStatus,
            isApprovedDoc: $isApprovedStatus,
            isVerified: $isVerifiedStatus,
            isRejectionFixable: $isRejectionFixable,
            isPhoto: false,
            trailingKey: $statusTrailingKey,
        );

        if ($statusTrailingKey === 'upload') {
            $section->addHiddenAction(
                'submit_status_file',
                $this->getID(),
                self::ACTION_UPLOAD_STATUS,
                'edit-status-upload-submit',
                $this->t('Save Status File'),
            );
        }

        $mobilityPanel->documentRow(
            title: $this->t('Proof of Status'),
            subtitle: $isVerifiedStatus
                ? $this->t('Status Verified Online')
                : (($isApprovedStatus || $isPendingStatus) ? $this->t('Document Uploaded') : $this->t('Replacement Required')),
            icon: 'badge',
            trailing: $statusTrailing,
            isError: !$isPendingStatus && !$isVerifiedStatus && !$isApprovedStatus,
            trailingKey: $statusTrailingKey === 'upload' ? 'status_upload' : $statusTrailingKey,
        );

        $section->addPanel($mobilityPanel, 'mobility_info');

        // 3. ESNcard Photo panel
        if ($application->getValue(ApplicationField::HasESNcard)) {
            $isPendingPhoto = in_array('Photo', $pendingDocuments, true) && $application->isPending();
            $isApprovedPhoto = !in_array('Photo', $rejectedDocuments, true);

            $photoTrailing = $this->buildDocumentTrailing(
                application: $application,
                isPendingDoc: $isPendingPhoto,
                isApprovedDoc: $isApprovedPhoto,
                isVerified: false,
                isRejectionFixable: $isRejectionFixable,
                isPhoto: true,
                trailingKey: $photoTrailingKey,
            );

            if ($photoTrailingKey === 'upload') {
                $section->addHiddenAction(
                    'submit_photo_file',
                    $this->getID(),
                    self::ACTION_UPLOAD_PHOTO,
                    'edit-photo-upload-submit',
                    $this->t('Save Photo File'),
                );
            }

            $photoPanel = (new DashboardPanel($this->t('ESNcard Photo')))
                ->documentRow(
                    title: $this->t('ESNcard Photo'),
                    subtitle: ($isApprovedPhoto || $isPendingPhoto)
                        ? $this->t('Photo Uploaded')
                        : $this->t('Replacement Required'),
                    icon: 'badge',
                    trailing: $photoTrailing,
                    isError: !$isPendingPhoto && !$isApprovedPhoto,
                    borderTop: false,
                    trailingKey: $photoTrailingKey === 'upload' ? 'photo_upload' : $photoTrailingKey,
                );

            $section->addPanel($photoPanel, 'esncard_photo');
        }

        return $section;
    }

    /**
     * {@inheritDoc}
     */
    public function validateAction(
        string               $action,
        array                &$form,
        FormStateInterface   $form_state,
        ApplicationInterface $application,
    ): void
    {
        // No custom validation required for application actions.
    }

    /**
     * {@inheritDoc}
     *
     * @throws EntityStorageException
     */
    public function submitAction(
        string               $action,
        array                &$form,
        FormStateInterface   $form_state,
        ApplicationInterface $application,
    ): void
    {
        match ($action) {
            self::ACTION_SAVE_PERSONAL => $this->submitPersonalInfo($form_state, $application),
            self::ACTION_SAVE_MOBILITY => $this->submitMobilityFields($form_state, $application),
            self::ACTION_UPLOAD_IDENTITY => $this->handleUpload('Identity', 'identity_upload', $form_state, $application),
            self::ACTION_UPLOAD_STATUS => $this->handleUpload('Status', 'status_upload', $form_state, $application),
            self::ACTION_UPLOAD_PHOTO => $this->handleUpload('Photo', 'photo_upload', $form_state, $application),
            default => null,
        };
    }

    /**
     * Static #process callback for identity/status document uploads.
     *
     * @param array<string, mixed> $element
     * @param array<string, mixed> $complete_form
     * @return array<string, mixed>
     * @noinspection PhpUnusedParameterInspection
     */
    public static function processFileUploadAttributes(array &$element, FormStateInterface $form_state, array &$complete_form): array
    {
        if (isset($element['upload'])) {
            $element['upload']['#attributes']['accept'] = 'image/jpeg, image/png, application/pdf';
        }
        return $element;
    }

    /**
     * Static #process callback for ESNcard photo uploads.
     *
     * @param array<string, mixed> $element
     * @param array<string, mixed> $complete_form
     * @return array<string, mixed>
     * @noinspection PhpUnusedParameterInspection
     */
    public static function processPhotoUploadAttributes(array &$element, FormStateInterface $form_state, array &$complete_form): array
    {
        if (isset($element['upload'])) {
            $element['upload']['#attributes']['accept'] = 'image/jpeg, image/png';
        }
        return $element;
    }

    /**
     * Builds either a DashboardBadge or a managed_file element for a document row.
     *
     * @param ?string $trailingKey Output parameter set to 'upload' when a managed_file upload element is returned, or 'status_badge' otherwise.
     * @return array<string, mixed>|DashboardBadge
     */
    private function buildDocumentTrailing(
        ApplicationInterface $application,
        bool                 $isPendingDoc,
        bool                 $isApprovedDoc,
        bool                 $isVerified,
        bool                 $isRejectionFixable,
        bool                 $isPhoto,
        ?string              &$trailingKey,
    ): array|DashboardBadge
    {
        $trailingKey = 'status_badge';

        if ($application->isPending()) {
            if ($isPendingDoc) {
                return new DashboardBadge($this->t('In Review'), BadgeVariant::Warning, 'schedule');
            }
            return new DashboardBadge(
                $isVerified ? $this->t('Verified') : $this->t('Approved'),
                BadgeVariant::Success,
                'check_circle',
            );
        }

        if ($application->isApproved()) {
            return new DashboardBadge(
                $isVerified ? $this->t('Verified') : $this->t('Approved'),
                BadgeVariant::Success,
                'check_circle',
            );
        }

        if ($application->isRejected()) {
            if ($isApprovedDoc) {
                return new DashboardBadge($this->t('Pending Issues'), BadgeVariant::Warning, 'warning_amber');
            }

            if ($isRejectionFixable) {
                $trailingKey = 'upload';
                return [
                    '#type' => 'managed_file',
                    '#title_display' => 'invisible',
                    '#upload_location' => 'membership://temp_uploads/',
                    '#upload_validators' => [
                        'file_validate_extensions' => [$isPhoto ? 'jpg jpeg png' : 'jpg jpeg png pdf'],
                        'file_validate_size' => [8 * 1024 * 1024],
                    ],
                    '#attributes' => [
                        'class' => ['auto-submit-file'],
                    ],
                    '#process' => [
                        ['\Drupal\file\Element\ManagedFile', 'processManagedFile'],
                        [self::class, $isPhoto ? 'processPhotoUploadAttributes' : 'processFileUploadAttributes'],
                    ],
                ];
            }

            return new DashboardBadge($this->t('Rejected'), BadgeVariant::Error, 'cancel');
        }

        return new DashboardBadge($this->t('In Review'), BadgeVariant::Warning, 'schedule');
    }

    /**
     * @throws EntityStorageException
     */
    private function submitPersonalInfo(FormStateInterface $form_state, ApplicationInterface $application): void
    {
        if ($form_state->get('is_approved_identity')) {
            return;
        }

        $changesMade = false;

        if ($application->getValue(ApplicationField::Name) != ($newName = trim((string)$form_state->getValue('name')))) {
            $application->setValue(ApplicationField::Name, $newName);
            $application->addApprovalStatus((new Status(ApprovalStatuses::Pending, 'Name', 'Changed'))->toString());
            $changesMade = true;
        }

        if ($application->getValue(ApplicationField::Surname) != ($newSurname = trim((string)$form_state->getValue('surname')))) {
            $application->setValue(ApplicationField::Surname, $newSurname);
            $application->addApprovalStatus((new Status(ApprovalStatuses::Pending, 'Surname', 'Changed'))->toString());
            $changesMade = true;
        }

        if ($application->getValue(ApplicationField::Nationality) != ($newNationality = trim((string)$form_state->getValue('nationality')))) {
            $application->setValue(ApplicationField::Nationality, $newNationality);
            $application->addApprovalStatus((new Status(ApprovalStatuses::Pending, 'Nationality', 'Changed'))->toString());
            $changesMade = true;
        }

        if ($application->getDateOfBirth()->format('Y-m-d') != ($newDateOfBirth = trim((string)$form_state->getValue('date_of_birth')))) {
            $application->setValue(
                ApplicationField::DateOfBirth,
                DrupalDateTime::createFromFormat('Y-m-d', $newDateOfBirth)->format('Y-m-d\TH:i:s'),
            );
            $application->addApprovalStatus((new Status(ApprovalStatuses::Pending, 'DateOfBirth', 'Changed'))->toString());
            $changesMade = true;
        }

        if ($changesMade) {
            $application->save();
            $this->messenger->addStatus($this->t('Your personal information has been updated.'));
        }
    }

    /**
     * @throws EntityStorageException
     */
    private function submitMobilityFields(FormStateInterface $form_state, ApplicationInterface $application): void
    {
        if ($form_state->get('is_approved_status')) {
            return;
        }

        $changesMade = false;

        if ($application->getValue(ApplicationField::MobilityStatus) != ($newMobilityStatus = trim((string)$form_state->getValue('mobility_status')))) {
            $application->setValue(ApplicationField::MobilityStatus, $newMobilityStatus);
            $changesMade = true;
        }

        if ($application->getValue(ApplicationField::HostInstitution) != ($newHostInstitution = trim((string)$form_state->getValue('host_institution')))) {
            $application->setValue(ApplicationField::HostInstitution, $newHostInstitution);
            $changesMade = true;
        }

        if ($changesMade) {
            $application->save();
            $this->messenger->addStatus($this->t('Your mobility information has been updated.'));
        }
    }

    /**
     * @throws EntityStorageException
     */
    private function handleUpload(string $fileType, string $fieldName, FormStateInterface $form_state, ApplicationInterface $application): void
    {
        $fids = $form_state->getValue($fieldName);
        if (!empty($fids) && isset($fids[0])) {
            $this->submitFile($fileType, (string)$fids[0], $application);
        }
    }

    /**
     * @throws EntityStorageException
     */
    private function submitFile(string $fileType, string $fileID, ApplicationInterface $application): void
    {
        $fileContents = $this->fileService->readFile($fileID);
        if (empty($fileContents)) {
            return;
        }

        [$existingFile, $filePrefix, $field, $successMessage, $errorMessage] = match ($fileType) {
            'Identity' => [
                $application->getIDDocument(),
                'id_document',
                ApplicationField::IdentityDocumentFileID,
                $this->t('Identity document uploaded successfully. Your application will be reviewed soon.'),
                $this->t('Identity document upload failed. Please try again later.'),
            ],
            'Status' => [
                $application->getStatusDocument(),
                'status',
                ApplicationField::StatusProofFileID,
                $this->t('Proof of status uploaded successfully. Your application will be reviewed soon.'),
                $this->t('Proof of status upload failed. Please try again later.'),
            ],
            'Photo' => [
                $application->getFacePhoto(),
                'face_photo',
                ApplicationField::FacePhotoFileID,
                $this->t('Face photo uploaded successfully. Your application will be reviewed soon.'),
                $this->t('Face photo upload failed. Please try again later.'),
            ],
        };

        if ($existingFile !== null) {
            if ($this->fileService->replaceFileData($existingFile->id(), $fileContents)) {
                $application->save();
                $this->messenger->addStatus($successMessage);
            } else {
                $this->messenger->addError($errorMessage);
                return;
            }
        } else {
            $createdFileID = $this->fileService->createApplicationFile(
                $fileContents,
                'membership://' . $application->id(),
                $filePrefix,
                $application->id(),
            );
            if ($createdFileID) {
                $application->setValue($field, $createdFileID);
                $application->save();
                $this->messenger->addStatus($successMessage);
            } else {
                $this->messenger->addError($errorMessage);
                return;
            }
        }

        if ($application->isRejected()) {
            foreach ($application->getAllReasons() as $reason) {
                if (in_array($reason->status, ApprovalStatuses::NegativeStatuses, true) && $reason->category == $fileType) {
                    $application->removeApprovalStatus($reason->toString());

                    $newPending = clone $reason;
                    $newPending->status = ApprovalStatuses::Pending;
                    $application->addApprovalStatus($newPending->toString());
                }
            }
        } else {
            $application->setValue(ApplicationField::ApprovalStatus, ApprovalStatuses::Pending);
        }

        $application->save();
    }
}
