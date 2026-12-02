<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Plugin\DashboardSection;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\esn_membership_manager\Entity\Application\Application;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Object\Status;
use Drupal\esn_membership_manager\Plugin\DashboardSection\ApplicationSection;
use Drupal\esn_membership_manager\Service\FileService;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Drupal\file\FileInterface;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use Exception;

/**
 * Unit tests for ApplicationSection plugin.
 *
 * @covers       \Drupal\esn_membership_manager\Plugin\DashboardSection\ApplicationSection
 * @uses         \Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\BadgeVariant
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardBadge
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder
 * @uses         \Drupal\esn_membership_manager\Object\Status
 * @uses         \Drupal\esn_membership_manager\Utility\Nationalities
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class ApplicationSectionTest extends MembershipManagerTestCase
{
    private const array PLUGIN_DEFINITION = [
        'id' => 'application',
        'label' => 'Application',
        'icon' => 'assignment_ind',
        'weight' => 10,
    ];

    private FileService $fileService;
    private MessengerInterface $messenger;
    private ApplicationSection $section;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        $extension = $this->createMock(Extension::class);
        $extension->method('getPath')->willReturn(dirname(__DIR__, 5));
        $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
        $moduleHandler->method('getModule')->with('esn_membership_manager')->willReturn($extension);

        $this->fileService = $this->createMock(FileService::class);
        $this->messenger = $this->createMock(MessengerInterface::class);

        $this->container->set('module_handler', $moduleHandler);
        $this->container->set('esn_membership_manager.file_service', $this->fileService);
        $this->container->set('messenger', $this->messenger);

        $this->section = ApplicationSection::create($this->container, [], 'application', self::PLUGIN_DEFINITION);
        $this->section->setStringTranslation($this->container->get('string_translation'));
    }

    /**
     * Tests metadata, nav item (including null when definition omits nav metadata), and quick actions.
     */
    public function testMetadataNavItemAndQuickActions(): void
    {
        $this->assertSame('application', $this->section->getID());
        $this->assertSame(10, $this->section->getWeight());

        $unpaidCardApp = $this->createMock(Application::class);
        $unpaidCardApp->method('isApproved')->willReturn(true);
        $unpaidCardApp->method('isPaid')->willReturn(false);
        $unpaidCardApp->method('isRejected')->willReturn(false);
        $unpaidCardApp->method('getValue')->willReturnMap([
            [ApplicationField::HasESNcard, true],
            [ApplicationField::PaymentLink, 'https://pay.example.com'],
        ]);

        $this->assertTrue($this->section->isApplicable($unpaidCardApp));
        $nav = $this->section->getNavItem($unpaidCardApp);
        $this->assertSame('assignment_ind', $nav->icon);
        $this->assertFalse($nav->hasAlert);

        $noNavSection = ApplicationSection::create($this->container, [], 'application', ['id' => 'application']);
        $this->assertNull($noNavSection->getNavItem($unpaidCardApp));

        $actions = $this->section->getQuickActions($unpaidCardApp);
        $this->assertCount(1, $actions);
        $this->assertSame('Pay for ESNcard', (string)$actions[0]->label);
        $this->assertSame(80, $actions[0]->priority);
        $this->assertTrue($actions[0]->external);

        $noCardApp = $this->createMock(Application::class);
        $noCardApp->method('isApproved')->willReturn(false);
        $noCardApp->method('isRejected')->willReturn(true);
        $noCardApp->method('getValue')->willReturnMap([
            [ApplicationField::HasESNcard, false],
        ]);
        $this->assertTrue($this->section->getNavItem($noCardApp)->hasAlert);
        $noCardActions = $this->section->getQuickActions($noCardApp);
        $this->assertCount(1, $noCardActions);
        $this->assertSame('#esncard', $noCardActions[0]->getHrefString());
        $this->assertSame(60, $noCardActions[0]->priority);

        $paidCardApp = $this->createMock(Application::class);
        $paidCardApp->method('isApproved')->willReturn(true);
        $paidCardApp->method('isPaid')->willReturn(true);
        $paidCardApp->method('getValue')->willReturnMap([
            [ApplicationField::HasESNcard, true],
        ]);
        $this->assertSame([], $this->section->getQuickActions($paidCardApp));
    }

    /**
     * Tests analyzeRejection() across approved, local/non-local eligibility, other/empty, and document reasons.
     */
    public function testAnalyzeRejectionVariants(): void
    {
        $approvedApp = $this->createMock(Application::class);
        $approvedApp->method('isRejected')->willReturn(false);
        $this->assertNull(ApplicationSection::analyzeRejection($approvedApp)['alert_text']);

        // Local eligibility issue followed by another reason (later reason ignored).
        $localApp = $this->createMock(Application::class);
        $localApp->method('isRejected')->willReturn(true);
        $localApp->method('getRejectionReasons')->willReturn([
            new Status(ApprovalStatuses::Rejected, 'Eligibility', 'Local'),
            new Status(ApprovalStatuses::Rejected, 'Identity', 'Blurry'),
        ]);
        $localResult = ApplicationSection::analyzeRejection($localApp);
        $this->assertFalse($localResult['is_fixable']);
        $this->assertSame([], $localResult['rejected_documents']);
        $this->assertStringContainsString('local student', (string)$localResult['alert_text']);

        // Non-local eligibility issue (fixable).
        $nonLocalApp = $this->createMock(Application::class);
        $nonLocalApp->method('isRejected')->willReturn(true);
        $nonLocalApp->method('getRejectionReasons')->willReturn([
            new Status(ApprovalStatuses::Rejected, 'Eligibility', 'NotEnrolled'),
        ]);
        $nonLocalResult = ApplicationSection::analyzeRejection($nonLocalApp);
        $this->assertTrue($nonLocalResult['is_fixable']);
        $this->assertStringContainsString('do not match any eligible categories', (string)$nonLocalResult['alert_text']);

        // Sole Other/Other reason.
        $otherApp = $this->createMock(Application::class);
        $otherApp->method('isRejected')->willReturn(true);
        $otherApp->method('getRejectionReasons')->willReturn([
            new Status(ApprovalStatuses::Rejected, 'Other', 'Other'),
        ]);
        $otherResult = ApplicationSection::analyzeRejection($otherApp);
        $this->assertTrue($otherResult['is_fixable']);
        $this->assertStringContainsString('review your information and documents', (string)$otherResult['alert_text']);

        // Status, Identity, and Photo reasons.
        $docApp = $this->createMock(Application::class);
        $docApp->method('isRejected')->willReturn(true);
        $docApp->method('getRejectionReasons')->willReturn([
            new Status(ApprovalStatuses::Rejected, 'Status', 'Expired'),
            new Status(ApprovalStatuses::Rejected, 'Identity', 'Blurry'),
            new Status(ApprovalStatuses::Rejected, 'Photo', 'Too dark'),
        ]);
        $docResult = ApplicationSection::analyzeRejection($docApp);
        $this->assertTrue($docResult['is_fixable']);
        $this->assertSame(['Status', 'Identity', 'Photo'], $docResult['rejected_documents']);
        $this->assertStringContainsString('Proof of Status is expired', (string)$docResult['alert_text']);
        $this->assertStringContainsString('Identity Document is blurry', (string)$docResult['alert_text']);
        $this->assertStringContainsString('Face Photo is too dark', (string)$docResult['alert_text']);
    }

    /**
     * Tests static #process upload attribute callbacks.
     */
    public function testProcessUploadAttributes(): void
    {
        $form = [];
        $formState = new FormState();

        $fileEl = ['upload' => ['#attributes' => []]];
        $processed = ApplicationSection::processFileUploadAttributes($fileEl, $formState, $form);
        $this->assertSame('image/jpeg, image/png, application/pdf', $processed['upload']['#attributes']['accept']);

        $photoEl = ['upload' => ['#attributes' => []]];
        $processedPhoto = ApplicationSection::processPhotoUploadAttributes($photoEl, $formState, $form);
        $this->assertSame('image/jpeg, image/png', $processedPhoto['upload']['#attributes']['accept']);
    }

    /**
     * Tests build() for a fixable rejected application with Identity, Status, and Photo uploads.
     */
    public function testBuildRejectedFixableApplicationWithAllUploads(): void
    {
        $application = $this->createApplicationMock(
            isRejected: true,
            rejectionReasons: [
                new Status(ApprovalStatuses::Rejected, 'Identity', 'Blurry'),
                new Status(ApprovalStatuses::Rejected, 'Status', 'Expired'),
                new Status(ApprovalStatuses::Rejected, 'Photo', 'Dark'),
            ],
            hasESNcard: true,
        );

        $formState = new FormState();
        $render = $this->section->build($application, $formState)->toRenderArray();

        $this->assertFalse($formState->get('is_approved_identity'));
        $this->assertFalse($formState->get('is_approved_status'));
        $this->assertArrayHasKey('identity_upload', $render['personal_info']['document']['item']);
        $this->assertArrayHasKey('status_upload', $render['mobility_info']['document']['item']);
        $this->assertArrayHasKey('photo_upload', $render['esncard_photo']['document']['item']);
        $this->assertArrayHasKey('submit_identity_file', $render['hidden_actions']);
        $this->assertArrayHasKey('submit_status_file', $render['hidden_actions']);
        $this->assertArrayHasKey('submit_photo_file', $render['hidden_actions']);
    }

    /**
     * Tests build() for a non-fixable rejected application (shows Rejected badge instead of upload).
     */
    public function testBuildRejectedNonFixableApplicationShowsRejectedBadge(): void
    {
        $application = $this->createApplicationMock(
            isRejected: true,
            rejectionReasons: [
                new Status(ApprovalStatuses::Rejected, 'Identity', 'Blurry'),
                new Status(ApprovalStatuses::Rejected, 'Eligibility', 'Local'),
            ],
        );

        $render = $this->section->build($application, new FormState())->toRenderArray();

        $this->assertSame('error', $render['personal_info']['document']['item']['status_badge']['#context']['variant']);
        $this->assertSame('warning', $render['mobility_info']['document']['item']['status_badge']['#context']['variant']);
    }

    /**
     * Tests build() for pending, approved (verified), and fallback (e.g. blacklisted) application states.
     */
    public function testBuildPendingApprovedAndFallbackStates(): void
    {
        // Pending with Identity pending, Status & Photo already approved.
        $pendingApp = $this->createApplicationMock(
            isPending: true,
            pendingReasons: [new Status(ApprovalStatuses::Pending, 'Identity', 'Changed')],
            hasESNcard: true,
        );
        $pendingRender = $this->section->build($pendingApp, new FormState())->toRenderArray();
        $this->assertSame('warning', $pendingRender['personal_info']['document']['item']['status_badge']['#context']['variant']);
        $this->assertSame('success', $pendingRender['mobility_info']['document']['item']['status_badge']['#context']['variant']);
        $this->assertSame('success', $pendingRender['esncard_photo']['document']['item']['status_badge']['#context']['variant']);

        // Approved with online-verified ID and Status.
        $approvedApp = $this->createApplicationMock(
            isApproved: true,
            hasVerifiedID: true,
            hasVerifiedStatus: true,
            hasESNcard: true,
        );
        $approvedRender = $this->section->build($approvedApp, new FormState())->toRenderArray();
        $this->assertSame('success', $approvedRender['personal_info']['document']['item']['status_badge']['#context']['variant']);
        $this->assertSame('Verified', (string)$approvedRender['personal_info']['document']['item']['status_badge']['#context']['label']);
        $this->assertSame('Identity Verified Online', (string)$approvedRender['personal_info']['document']['item']['info']['#context']['subtitle']);
        $this->assertSame('Status Verified Online', (string)$approvedRender['mobility_info']['document']['item']['info']['#context']['subtitle']);
        $this->assertSame('Photo Uploaded', (string)$approvedRender['esncard_photo']['document']['item']['info']['#context']['subtitle']);

        // Fallback state (neither pending, approved, nor rejected — e.g. Blacklisted).
        $otherStateApp = $this->createApplicationMock();
        $otherRender = $this->section->build($otherStateApp, new FormState())->toRenderArray();
        $this->assertSame('warning', $otherRender['personal_info']['document']['item']['status_badge']['#context']['variant']);
    }

    /**
     * Tests validateAction() and unknown submitAction() are safe no-ops.
     *
     * @throws EntityStorageException
     */
    public function testValidateActionAndUnknownSubmitAction(): void
    {
        $form = [];
        $formState = new FormState();
        $application = $this->createMock(Application::class);
        $application->expects($this->never())->method('save');

        $this->section->validateAction(ApplicationSection::ACTION_SAVE_PERSONAL, $form, $formState, $application);
        $this->section->submitAction('unknown_action', $form, $formState, $application);

        $this->assertEmpty($formState->getErrors());
    }

    /**
     * Tests submitPersonalInfo skips saving when identity is already approved.
     *
     * @throws EntityStorageException
     */
    public function testSubmitPersonalInfoSkipsWhenApprovedIdentity(): void
    {
        $form = [];
        $formState = new FormState();
        $formState->set('is_approved_identity', true);
        $application = $this->createMock(Application::class);
        $application->expects($this->never())->method('save');

        $this->section->submitAction(ApplicationSection::ACTION_SAVE_PERSONAL, $form, $formState, $application);
    }

    /**
     * Tests submitPersonalInfo updates changed fields and marks statuses pending.
     *
     * @throws EntityStorageException
     */
    public function testSubmitPersonalInfoWithChanges(): void
    {
        $form = [];
        $formState = new FormState();
        $formState->setValues([
            'name' => 'Alice',
            'surname' => 'Smith',
            'nationality' => 'GR',
            'date_of_birth' => '2000-05-15',
        ]);

        $application = $this->createMock(Application::class);
        $application->method('getValue')->willReturnMap([
            [ApplicationField::Name, 'Bob'],
            [ApplicationField::Surname, 'Jones'],
            [ApplicationField::Nationality, 'CY'],
        ]);
        $application->method('getDateOfBirth')->willReturn(new DrupalDateTime('1999-01-01'));
        $application->expects($this->exactly(4))->method('setValue');
        $application->expects($this->exactly(4))->method('addApprovalStatus');
        $application->expects($this->once())->method('save');

        $this->messenger->expects($this->once())
            ->method('addStatus')
            ->with($this->matchesString('Your personal information has been updated.'));

        $this->section->submitAction(ApplicationSection::ACTION_SAVE_PERSONAL, $form, $formState, $application);
    }

    /**
     * Tests submitMobilityFields skips when status is approved and updates changed values otherwise.
     *
     * @throws EntityStorageException
     */
    public function testSubmitMobilityFieldsSkipAndWithChanges(): void
    {
        $form = [];

        $approvedState = new FormState();
        $approvedState->set('is_approved_status', true);
        $untouchedApp = $this->createMock(Application::class);
        $untouchedApp->expects($this->never())->method('save');
        $this->section->submitAction(ApplicationSection::ACTION_SAVE_MOBILITY, $form, $approvedState, $untouchedApp);

        $formState = new FormState();
        $formState->setValues([
            'mobility_status' => 'Erasmus+ Studies',
            'host_institution' => 'University of Cyprus',
        ]);

        $application = $this->createMock(Application::class);
        $application->method('getValue')->willReturnMap([
            [ApplicationField::MobilityStatus, 'Old'],
            [ApplicationField::HostInstitution, 'Old Inst'],
        ]);
        $application->expects($this->exactly(2))->method('setValue');
        $application->expects($this->once())->method('save');

        $this->messenger->expects($this->once())
            ->method('addStatus')
            ->with($this->matchesString('Your mobility information has been updated.'));

        $this->section->submitAction(ApplicationSection::ACTION_SAVE_MOBILITY, $form, $formState, $application);
    }

    /**
     * Tests uploading a new identity document on a rejected application transitions rejection reasons to pending.
     *
     * @throws EntityStorageException
     */
    public function testSubmitIdentityFileNewFileOnRejectedApplication(): void
    {
        $form = [];
        $formState = new FormState();
        $formState->setValue('identity_upload', ['fid_100']);

        $negStatus = new Status(ApprovalStatuses::Rejected, 'Identity', 'Document unreadable');

        $application = $this->createMock(Application::class);
        $application->method('id')->willReturn('42');
        $application->method('getIDDocument')->willReturn(null);
        $application->method('isRejected')->willReturn(true);
        $application->method('getAllReasons')->willReturn([$negStatus]);
        $application->expects($this->once())->method('setValue')->with(ApplicationField::IdentityDocumentFileID, 'new_file_id');
        $application->expects($this->once())->method('removeApprovalStatus')->with($negStatus->toString());
        $application->expects($this->once())->method('addApprovalStatus');
        $application->expects($this->atLeastOnce())->method('save');

        $this->fileService->method('readFile')->with('fid_100')->willReturn('file_data');
        $this->fileService->expects($this->once())
            ->method('createApplicationFile')
            ->with('file_data', 'membership://42', 'id_document', '42')
            ->willReturn('new_file_id');

        $this->messenger->expects($this->once())
            ->method('addStatus')
            ->with($this->matchesString('Identity document uploaded successfully. Your application will be reviewed soon.'));

        $this->section->submitAction(ApplicationSection::ACTION_UPLOAD_IDENTITY, $form, $formState, $application);
    }

    /**
     * Tests empty readFile() and createApplicationFile() failure paths.
     *
     * @throws EntityStorageException
     */
    public function testSubmitFileEmptyReadAndCreateFailure(): void
    {
        $form = [];

        $application = $this->createMock(Application::class);
        $application->method('id')->willReturn('42');
        $application->method('getIDDocument')->willReturn(null);
        $application->expects($this->never())->method('save');

        $this->fileService->method('readFile')->willReturnOnConsecutiveCalls('', 'valid_data');
        $this->fileService->expects($this->once())->method('createApplicationFile')->willReturn(null);

        $this->messenger->expects($this->once())
            ->method('addError')
            ->with($this->matchesString('Identity document upload failed. Please try again later.'));

        $formState = new FormState();
        $formState->setValue('identity_upload', ['fid_empty']);
        $this->section->submitAction(ApplicationSection::ACTION_UPLOAD_IDENTITY, $form, $formState, $application);

        $formState->setValue('identity_upload', ['fid_fail']);
        $this->section->submitAction(ApplicationSection::ACTION_UPLOAD_IDENTITY, $form, $formState, $application);
    }

    /**
     * Tests replacing existing status and photo documents on success and failure.
     *
     * @throws EntityStorageException
     */
    public function testSubmitStatusAndPhotoExistingFileSuccessAndFailure(): void
    {
        $form = [];
        $formState = new FormState();
        $formState->setValue('status_upload', ['fid_status']);

        $existingDoc = $this->createMock(FileInterface::class);
        $existingDoc->method('id')->willReturn('status_file_1');

        $application = $this->createMock(Application::class);
        $application->method('getStatusDocument')->willReturn($existingDoc);
        $application->method('isRejected')->willReturn(false);

        $this->fileService->method('readFile')->willReturn('content');
        $this->fileService->method('replaceFileData')->willReturnOnConsecutiveCalls(true, false);

        $this->messenger->expects($this->once())
            ->method('addStatus')
            ->with($this->matchesString('Proof of status uploaded successfully. Your application will be reviewed soon.'));
        $this->messenger->expects($this->once())
            ->method('addError')
            ->with($this->matchesString('Face photo upload failed. Please try again later.'));

        $this->section->submitAction(ApplicationSection::ACTION_UPLOAD_STATUS, $form, $formState, $application);

        $photoDoc = $this->createMock(FileInterface::class);
        $photoDoc->method('id')->willReturn('photo_file_1');
        $application2 = $this->createMock(Application::class);
        $application2->method('getFacePhoto')->willReturn($photoDoc);

        $formState2 = new FormState();
        $formState2->setValue('photo_upload', ['fid_photo']);
        $this->section->submitAction(ApplicationSection::ACTION_UPLOAD_PHOTO, $form, $formState2, $application2);
    }

    /**
     * @param Status[] $rejectionReasons
     * @param Status[] $pendingReasons
     */
    private function createApplicationMock(
        bool  $isPending = false,
        bool  $isApproved = false,
        bool  $isRejected = false,
        array $rejectionReasons = [],
        array $pendingReasons = [],
        bool  $hasVerifiedID = false,
        bool  $hasVerifiedStatus = false,
        bool  $hasESNcard = false,
    ): Application
    {
        $application = $this->createMock(Application::class);
        $application->method('isPending')->willReturn($isPending);
        $application->method('isApproved')->willReturn($isApproved);
        $application->method('isRejected')->willReturn($isRejected);
        $application->method('getRejectionReasons')->willReturn($rejectionReasons);
        $application->method('getPendingReasons')->willReturn($pendingReasons);
        $application->method('getDateOfBirth')->willReturn(new DrupalDateTime('2000-01-01'));
        $application->method('getValue')->willReturnMap([
            [ApplicationField::HasVerifiedID, $hasVerifiedID],
            [ApplicationField::HasVerifiedStatus, $hasVerifiedStatus],
            [ApplicationField::HasESNcard, $hasESNcard],
            [ApplicationField::Name, 'John'],
            [ApplicationField::Surname, 'Doe'],
            [ApplicationField::Nationality, 'CY'],
            [ApplicationField::MobilityStatus, 'Erasmus'],
            [ApplicationField::HostInstitution, 'UCY'],
        ]);

        return $application;
    }
}
