<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Service;

use Drupal\esn_membership_manager\Service\FileService;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;

/**
 * Tests for FileService.
 *
 * @covers \Drupal\esn_membership_manager\Service\FileService
 * @group esn_membership_manager
 */
class FileServiceTest extends MembershipManagerTestCase {

  public function testCreateApplicationFileWithApplicationID(): void {
    $fileService = $this->getMockBuilder(FileService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['createFile'])
      ->getMock();

    $fileService->expects($this->once())
      ->method('createFile')
      ->with(
        'raw-file-data',
        'membership://proofs',
        'proof_123',
        'esn_membership_manager',
        ['membership_application' => 123],
      )
      ->willReturn('42');

    $result = $fileService->createApplicationFile('raw-file-data', 'membership://proofs', 'proof_123', 123);
    $this->assertEquals('42', $result);
  }

  public function testCreateApplicationFileWithoutApplicationID(): void {
    $fileService = $this->getMockBuilder(FileService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['createFile'])
      ->getMock();

    $fileService->expects($this->once())
      ->method('createFile')
      ->with(
        'raw-file-data',
        'membership://proofs',
        'proof_temp',
        'esn_membership_manager',
        [],
      )
      ->willReturn(NULL);

    $result = $fileService->createApplicationFile('raw-file-data', 'membership://proofs', 'proof_temp', NULL);
    $this->assertNull($result);
  }

  public function testSaveApplicationFileWithApplicationID(): void {
    $fileService = $this->getMockBuilder(FileService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['saveFile'])
      ->getMock();

    $fileService->expects($this->once())
      ->method('saveFile')
      ->with(
        42,
        'esn_membership_manager',
        ['membership_application' => 'app-99'],
      )
      ->willReturn(TRUE);

    $result = $fileService->saveApplicationFile(42, 'app-99');
    $this->assertTrue($result);
  }

  public function testSaveApplicationFileWithoutApplicationID(): void {
    $fileService = $this->getMockBuilder(FileService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['saveFile'])
      ->getMock();

    $fileService->expects($this->once())
      ->method('saveFile')
      ->with(
        42,
        'esn_membership_manager',
        [],
      )
      ->willReturn(FALSE);

    $result = $fileService->saveApplicationFile(42, NULL);
    $this->assertFalse($result);
  }

  public function testDeleteApplicationFileWithApplicationID(): void {
    $fileService = $this->getMockBuilder(FileService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['deleteFile'])
      ->getMock();

    $fileService->expects($this->once())
      ->method('deleteFile')
      ->with(
        42,
        'esn_membership_manager',
        ['membership_application' => 555],
      )
      ->willReturn(TRUE);

    $result = $fileService->deleteApplicationFile(42, 555);
    $this->assertTrue($result);
  }

  public function testDeleteApplicationFileWithoutApplicationID(): void {
    $fileService = $this->getMockBuilder(FileService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['deleteFile'])
      ->getMock();

    $fileService->expects($this->once())
      ->method('deleteFile')
      ->with(
        42,
        'esn_membership_manager',
        [],
      )
      ->willReturn(FALSE);

    $result = $fileService->deleteApplicationFile(42, NULL);
    $this->assertFalse($result);
  }

}
