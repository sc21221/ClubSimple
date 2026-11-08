<?php

declare(strict_types=1);

namespace Clubmanager\Controllers;

use Clubmanager\Core\Controller;
use Clubmanager\Core\Database;
use Clubmanager\Core\Logger;
use Clubmanager\Core\Request;
use Clubmanager\Repositories\InstrumentRepository;
use Clubmanager\Services\InstrumentDocumentStorage;

class InstrumentController extends Controller
{
    private InstrumentRepository $repo;
    private InstrumentDocumentStorage $storage;

    public function __construct()
    {
        $this->repo = new InstrumentRepository();
        $this->storage = new InstrumentDocumentStorage();
    }

    public function index(Request $request): void
    {
        $search = $request->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $instruments = $this->repo->getAll();
        if ($search !== '') {
            $instruments = array_values(array_filter($instruments, static fn(array $item): bool =>
                mb_stripos($item['name'], $search) !== false || mb_stripos($item['serial_number'] ?? '', $search) !== false));
        }
        $members = Database::fetchAll('SELECT `id`, `first_name`, `last_name` FROM `members`');
        $names = [];
        foreach ($members as $member) {
            $names[$member['id']] = trim($member['first_name'] . ' ' . $member['last_name']);
        }
        foreach ($instruments as &$instrument) {
            $instrument['member_name'] = $names[$instrument['member_id'] ?? ''] ?? null;
        }
        unset($instrument);
        $this->render('instruments/index', compact('instruments', 'search'));
    }

    public function create(Request $request): void
    {
        $this->form(null);
    }

    public function edit(Request $request, int|string $id): void
    {
        $instrument = $this->instrument($id);
        if ($instrument !== null) { $this->form($instrument); }
    }

    public function show(Request $request, int|string $id): void
    {
        $instrument = $this->instrument($id);
        if ($instrument === null) { return; }
        $member = $instrument['member_id'] === null ? null : Database::fetchOne('SELECT `first_name`, `last_name` FROM `members` WHERE `id` = ?', [(int) $instrument['member_id']]);
        $instrument['member_name'] = $member === null ? null : trim($member['first_name'] . ' ' . $member['last_name']);
        $documents = $this->repo->getDocuments((int) $id);
        $this->render('instruments/show', compact('instrument', 'documents'));
    }

    public function store(Request $request): void
    {
        if (!$this->validateCsrf($request)) { return; }
        $data = $this->instrumentData($request);
        if ($data === null) { $this->redirect('/instruments/create'); return; }
        try {
            $id = $this->repo->create($data);
            $this->flash('success', __('instrument_saved'));
            $this->redirect('/instruments/' . $id);
        } catch (\Throwable $e) {
            Logger::error('Instrument konnte nicht angelegt werden.', ['exception' => $e->getMessage()]);
            $this->flash('danger', __('instrument_create_failed'));
            $this->redirect('/instruments/create');
        }
    }

    public function update(Request $request, int|string $id): void
    {
        if (!$this->validateCsrf($request) || $this->instrument($id) === null) { return; }
        $data = $this->instrumentData($request);
        if ($data === null) { $this->redirect('/instruments/' . (int) $id . '/edit'); return; }
        try {
            $this->repo->update((int) $id, $data);
            $this->flash('success', __('instrument_updated'));
        } catch (\Throwable $e) {
            Logger::error('Instrument konnte nicht aktualisiert werden.', ['exception' => $e->getMessage()]);
            $this->flash('danger', __('instrument_update_failed'));
        }
        $this->redirect('/instruments/' . (int) $id);
    }

    public function delete(Request $request, int|string $id): void
    {
        if (!$this->validateCsrf($request) || $this->instrument($id) === null) { return; }
        try {
            $deleted = $this->repo->delete((int) $id);
            $this->flash($deleted ? 'success' : 'danger', __($deleted ? 'instrument_deleted' : 'instrument_delete_blocked'));
        } catch (\Throwable $e) {
            Logger::error('Instrument konnte nicht gelöscht werden.', ['exception' => $e->getMessage()]);
            $this->flash('danger', __('instrument_delete_failed'));
        }
        $this->redirect('/instruments');
    }

    public function addDocument(Request $request, int|string $id): void
    {
        if (!$this->validateCsrf($request) || $this->instrument($id) === null) { return; }
        $type = $request->post('type');
        $title = $request->post('title');
        $date = $request->post('document_date', '');
        $description = $request->post('description', '');
        $upload = $_FILES['file'] ?? null;
        if (!is_string($type) || !in_array($type, ['loan_contract', 'insurance', 'maintenance', 'repair'], true)
            || !is_string($title) || trim($title) === '' || mb_strlen(trim($title)) > 255
            || !is_string($description) || !is_string($date) || !$this->validDate($date)
            || ($upload !== null && !is_array($upload))) {
            $this->flash('danger', __('validation_error'));
            $this->redirect('/instruments/' . (int) $id);
            return;
        }
        $key = null;
        try {
            $data = ['type' => $type, 'title' => trim($title), 'document_date' => $date === '' ? null : $date, 'description' => $description];
            if ($upload !== null && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
                $name = $upload['name'] ?? null;
                if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 255 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
                    throw new \InvalidArgumentException('Ungültiger Dateiname.');
                }
                $key = $this->storage->storeUpload($upload);
                $file = $this->storage->read($key);
                $data += ['storage_key' => $key, 'file_name' => basename(str_replace('\\', '/', $name)), 'mime_type' => $file['mime'], 'file_size' => strlen($file['content'])];
            }
            $this->repo->addDocument((int) $id, $data);
            $this->flash('success', __('instrument_document_saved'));
        } catch (\Throwable $e) {
            if ($key !== null) {
                try { $this->storage->delete($key); } catch (\Throwable $cleanup) { Logger::error('Datei konnte nach Datenbankfehler nicht entfernt werden.', ['exception' => $cleanup->getMessage()]); }
            }
            Logger::error('Nachweis konnte nicht gespeichert werden.', ['exception' => $e->getMessage()]);
            $this->flash('danger', __($e instanceof \InvalidArgumentException ? 'validation_error' : 'instrument_document_save_failed'));
        }
        $this->redirect('/instruments/' . (int) $id);
    }

    public function downloadDocument(Request $request, int|string $id, int|string $documentId): void
    {
        $this->sendDocument($id, $documentId, 'attachment');
    }

    public function previewDocument(Request $request, int|string $id, int|string $documentId): void
    {
        $this->sendDocument($id, $documentId, 'inline');
    }

    private function sendDocument(int|string $id, int|string $documentId, string $disposition): void
    {
        $document = $this->document($id, $documentId);
        if ($document === null || $document['storage_key'] === null) { http_response_code(404); return; }
        try {
            $file = $this->storage->read($document['storage_key']);
            header('Content-Type: ' . $file['mime']);
            header('Content-Disposition: ' . $disposition . '; filename="download"; filename*=UTF-8\'\'' . rawurlencode($document['file_name']));
            header('Content-Length: ' . strlen($file['content']));
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: sandbox; default-src 'none'");
            header('Cache-Control: private, no-store');
            echo $file['content'];
        } catch (\Throwable $e) {
            Logger::error('Nachweisdatei konnte nicht gelesen werden.', ['exception' => $e->getMessage()]);
            http_response_code(404);
        }
    }

    public function deleteDocument(Request $request, int|string $id, int|string $documentId): void
    {
        if (!$this->validateCsrf($request)) { return; }
        $document = $this->document($id, $documentId);
        if ($document === null) { http_response_code(404); return; }
        $fileDeleted = false;
        try {
            if ($document['storage_key'] !== null) {
                $this->storage->delete($document['storage_key']);
                $fileDeleted = true;
            }
        } catch (\Throwable $e) {
            Logger::error('Nachweisdatei konnte nicht gelöscht werden; Datenbankeintrag bleibt erhalten.', ['instrument_id' => (int) $id, 'document_id' => (int) $documentId, 'exception' => $e->getMessage()]);
            $this->flash('danger', __('instrument_document_file_delete_failed'));
            $this->redirect('/instruments/' . (int) $id);
            return;
        }
        try {
            if (!$this->repo->deleteDocument((int) $id, (int) $documentId)) {
                throw new \RuntimeException('Nachweis-Datenbankeintrag wurde nicht gelöscht.');
            }
            $this->flash('success', __('instrument_document_deleted'));
        } catch (\Throwable $e) {
            Logger::error($fileDeleted ? 'Nachweisdatei gelöscht, aber Datenbankeintrag konnte nicht gelöscht werden.' : 'Nachweis-Datenbankeintrag konnte nicht gelöscht werden.', ['instrument_id' => (int) $id, 'document_id' => (int) $documentId, 'exception' => $e->getMessage()]);
            $this->flash('danger', __('instrument_document_delete_failed'));
        }
        $this->redirect('/instruments/' . (int) $id);
    }

    private function form(?array $instrument): void
    {
        $members = Database::fetchAll('SELECT `id`, `first_name`, `last_name` FROM `members` ORDER BY `last_name`, `first_name`, `id`');
        $this->render('instruments/form', compact('instrument', 'members'));
    }

    private function instrument(int|string $id): ?array
    {
        $instrument = $this->validId($id) ? $this->repo->findById((int) $id) : null;
        if ($instrument === null) { http_response_code(404); }
        return $instrument;
    }

    private function document(int|string $id, int|string $documentId): ?array
    {
        if (!$this->validId($id) || !$this->validId($documentId) || $this->repo->findById((int) $id) === null) { return null; }
        foreach ($this->repo->getDocuments((int) $id) as $document) {
            if ((int) $document['id'] === (int) $documentId) { return $document; }
        }
        return null;
    }

    private function instrumentData(Request $request): ?array
    {
        $name = $request->post('name');
        $serial = $request->post('serial_number', '');
        $year = $request->post('manufacture_year', '');
        $condition = $request->post('condition', '');
        $ownership = $request->post('ownership_type');
        $member = $request->post('member_id', '');
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100
            || !is_string($serial) || mb_strlen(trim($serial)) > 100 || !is_string($condition)
            || !is_string($ownership) || !in_array($ownership, ['club', 'loan'], true)
            || (!is_string($year) && !is_int($year)) || ((string) $year !== '' && (!preg_match('/\A[0-9]{4}\z/', (string) $year) || (int) $year < 1))
            || ($member !== '' && $member !== null && (!$this->validId($member) || Database::fetchOne('SELECT `id` FROM `members` WHERE `id` = ?', [(int) $member]) === null))) {
            $this->flash('danger', __('instrument_validation_error'));
            return null;
        }
        return ['name' => trim($name), 'serial_number' => trim($serial) === '' ? null : trim($serial), 'manufacture_year' => (string) $year === '' ? null : (int) $year,
            'condition' => $condition === '' ? null : $condition, 'ownership_type' => $ownership, 'member_id' => $member === '' || $member === null ? null : (int) $member];
    }

    private function validId(mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && preg_match('/\A[1-9][0-9]*\z/', (string) $id) === 1 && filter_var($id, FILTER_VALIDATE_INT) !== false;
    }

    private function validDate(string $date): bool
    {
        return $date === '' || (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) === 1
            && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)));
    }
}