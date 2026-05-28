<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\BackupModule;
use App\Helpers\InstanceContext;
use App\Helpers\Logger;
use App\Helpers\ProxySqlError;
use App\Helpers\Session;
use App\Models\ConfigBackupModel;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Module-aware ProxySQL configuration backup and restore controller.
 */
final class BackupController extends BaseController
{
    private ConfigBackupModel $backups;

    public function __construct()
    {
        $this->backups = new ConfigBackupModel();
    }

    public function index(): void
    {
        $this->requireAuth();

        try {
            InstanceContext::current();
            $backupList = $this->backups->listForInstance();
        } catch (Throwable $e) {
            Logger::error('Backup list failed', ['message' => $e->getMessage()]);
            Session::flash('error', 'Unable to load configuration backups.');
            $backupList = [];
        }

        $this->render('backups/index', [
            'backups' => $backupList,
            'modules' => BackupModule::ALL,
            'restoreModes' => $this->restoreModes(),
        ], 'Configuration Backups');
    }

    public function create(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $modules = $_POST['modules'] ?? [];
        $notes = $_POST['notes'] ?? null;

        if (!is_array($modules)) {
            Session::flash('error', 'Select at least one module to back up.');
            redirect('/backups');
        }

        try {
            $backup = $this->backups->createManual(
                $modules,
                is_string($notes) && trim($notes) !== '' ? trim($notes) : null
            );
            Session::flash('success', sprintf('Backup %s created successfully.', $backup['backup_id']));
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Manual backup failed', ['message' => $e->getMessage()]);
            Session::flash('error', ProxySqlError::message($e, 'Unable to create configuration backup.'));
        }

        redirect('/backups');
    }

    public function view(): void
    {
        $this->requireAuth();

        $backupId = $_GET['backup_id'] ?? '';
        if (!is_string($backupId) || $backupId === '') {
            Session::flash('error', 'Backup ID is required.');
            redirect('/backups');
        }

        try {
            $backup = $this->backups->find($backupId);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            redirect('/backups');
        }

        $this->render('backups/view', [
            'backup' => $backup,
            'restoreModes' => $this->restoreModes(),
        ], 'View Backup');
    }

    public function compare(): void
    {
        $this->requireAuth();

        $backupId = $_GET['backup_id'] ?? '';
        if (!is_string($backupId) || $backupId === '') {
            Session::flash('error', 'Backup ID is required.');
            redirect('/backups');
        }

        try {
            InstanceContext::current();
            $comparison = $this->backups->compare($backupId);
            $backup = $this->backups->find($backupId);
        } catch (Throwable $e) {
            Logger::error('Backup compare failed', ['backup_id' => $backupId, 'message' => $e->getMessage()]);
            Session::flash('error', ProxySqlError::message($e, 'Unable to compare backup against current configuration.'));
            redirect('/backups');
        }

        $this->render('backups/compare', [
            'backup' => $backup,
            'comparison' => $comparison,
            'restoreModes' => $this->restoreModes(),
        ], 'Compare Backup');
    }

    public function download(): void
    {
        $this->requireAuth();

        $backupId = $_GET['backup_id'] ?? '';
        if (!is_string($backupId) || $backupId === '') {
            Session::flash('error', 'Backup ID is required.');
            redirect('/backups');
        }

        try {
            $export = $this->backups->exportDownload($backupId);
            $encoded = json_encode($export['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                throw new RuntimeException('Unable to encode backup file.');
            }

            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
            echo $encoded;
            exit;
        } catch (Throwable $e) {
            Logger::error('Backup download failed', ['backup_id' => $backupId, 'message' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
            redirect('/backups');
        }
    }

    public function upload(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $upload = $_FILES['backup_file'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Select a valid backup JSON file to upload.');
            redirect('/backups');
        }

        $tmpName = $upload['tmp_name'] ?? '';
        if (!is_string($tmpName) || $tmpName === '' || !is_uploaded_file($tmpName)) {
            Session::flash('error', 'Invalid uploaded backup file.');
            redirect('/backups');
        }

        $raw = file_get_contents($tmpName);
        if (!is_string($raw) || trim($raw) === '') {
            Session::flash('error', 'Uploaded backup file is empty.');
            redirect('/backups');
        }

        $notes = $_POST['notes'] ?? null;

        try {
            $backup = $this->backups->importUploaded(
                $raw,
                is_string($notes) && trim($notes) !== '' ? trim($notes) : null
            );
            Session::flash('success', sprintf('Uploaded backup imported as %s.', $backup['backup_id']));
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Backup upload failed', ['message' => $e->getMessage()]);
            Session::flash('error', ProxySqlError::message($e, 'Unable to import uploaded backup.'));
        }

        redirect('/backups');
    }

    public function restore(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->verifyActiveInstance();

        $backupId = $_POST['backup_id'] ?? '';
        $mode = $_POST['restore_mode'] ?? '';
        $confirm = $_POST['confirm_restore'] ?? '';

        if (!is_string($backupId) || $backupId === '') {
            Session::flash('error', 'Backup ID is required.');
            redirect('/backups');
        }

        if (!is_string($mode) || !array_key_exists($mode, $this->restoreModes())) {
            Session::flash('error', 'Select a valid restore mode.');
            redirect('/backups/view?backup_id=' . rawurlencode($backupId));
        }

        if ($confirm !== 'RESTORE') {
            Session::flash('error', 'Type RESTORE to confirm this operation.');
            redirect('/backups/compare?backup_id=' . rawurlencode($backupId));
        }

        try {
            $comparison = $this->backups->compare($backupId);
            if (!$comparison['has_changes']) {
                Session::flash('error', 'Current configuration already matches this backup. Restore aborted.');
                redirect('/backups/compare?backup_id=' . rawurlencode($backupId));
            }

            $result = $this->backups->restore($backupId, $mode);
            $message = sprintf(
                'Backup %s restored (%s). Health check: %s.',
                $backupId,
                $this->restoreModes()[$mode],
                ($result['health']['ok'] ?? false) ? 'passed' : 'failed'
            );
            Session::flash(($result['health']['ok'] ?? false) ? 'success' : 'error', $message);
        } catch (Throwable $e) {
            Logger::error('Backup restore failed', [
                'backup_id' => $backupId,
                'mode' => $mode,
                'message' => $e->getMessage(),
            ]);
            Session::flash('error', ProxySqlError::message($e, 'Backup restore failed.'));
        }

        redirect('/backups');
    }

    /**
     * @return array<string, string>
     */
    private function restoreModes(): array
    {
        return [
            ConfigBackupModel::MODE_CONFIG_ONLY => 'Restore Config Only',
            ConfigBackupModel::MODE_CONFIG_LOAD_RUNTIME => 'Restore + Load Runtime',
            ConfigBackupModel::MODE_CONFIG_LOAD_SAVE => 'Restore + Load + Save Disk',
        ];
    }
}
