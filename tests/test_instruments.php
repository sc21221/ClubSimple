<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/mariadb.php';

use Clubmanager\Core\Database;
use Clubmanager\Database\DatabaseInitializer;
use Clubmanager\Repositories\InstrumentRepository;

$check = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "[PASS] $message\n";
};
$db = testDatabase();
DatabaseInitializer::initialize($db);
useTestDatabase($db);
$repo = new InstrumentRepository();
$memberId = (int) $db->query('SELECT id FROM members LIMIT 1')->fetchColumn();
$id = $repo->create(['name' => 'Trompete', 'ownership_type' => 'club', 'member_id' => $memberId, 'serial_number' => 'S1', 'manufacture_year' => 1995, 'condition' => 'gut']);
$check($repo->findById($id)['serial_number'] === 'S1' && count($repo->getForMember($memberId)) === 1, 'Instrument und Mitgliedszuordnung gespeichert');
$check($repo->update($id, ['name' => 'Horn', 'ownership_type' => 'loan']) && $repo->findById($id)['member_id'] === null, 'Instrument aktualisiert und Zuordnung entfernt');
$text = $repo->addDocument($id, ['type' => 'loan_contract', 'title' => 'Vertrag', 'description' => 'Text']);
$data = ['type' => 'repair', 'title' => 'Reparatur', 'description' => 'Ventil', 'storage_key' => str_repeat('a', 64), 'file_name' => 'rechnung.pdf', 'mime_type' => 'application/pdf', 'file_size' => 123];
$file = $repo->addDocument($id, $data);
$docs = $repo->getDocuments($id);
$check(count($docs) === 2 && $docs[0]['description'] === 'Text' && $docs[0]['storage_key'] === null && $docs[1]['description'] === 'Ventil' && $docs[1]['file_name'] === 'rechnung.pdf' && (int) $docs[1]['file_size'] === 123, 'Text und Dateimetadaten gespeichert');
$data['file_name'] = 'neu.pdf';
$check(!$repo->updateDocument($id + 1, $file, $data) && $repo->updateDocument($id, $file, $data) && $repo->getDocuments($id)[1]['file_name'] === 'neu.pdf', 'Nachweisänderung auf Instrument begrenzt');
foreach ([['storage_key' => '../unsicher'], ['storage_key' => str_repeat('b', 64)], ['storage_key' => str_repeat('b', 64), 'file_name' => 'x', 'mime_type' => 'x', 'file_size' => -1]] as $invalid) {
    try { $repo->addDocument($id, ['type' => 'maintenance', 'title' => 'Test'] + $invalid); throw new RuntimeException('Ungültige Metadaten akzeptiert'); }
    catch (InvalidArgumentException $e) { }
}
$check(count($repo->getDocuments($id)) === 2, 'Ungültige Dateimetadaten abgewiesen');
$check(!$repo->delete($id) && !$repo->deleteDocument($id + 1, $file), 'Nachweise schützen Instrument und sind zugeordnet');
$check($repo->deleteDocument($id, $text) && $repo->deleteDocument($id, $file) && $repo->delete($id), 'Nachweise und Instrument gelöscht');
$migration = testDatabase();
$migration->exec('CREATE TABLE members (id INTEGER PRIMARY KEY); INSERT INTO members VALUES (1)');
$sql = file_get_contents(__DIR__ . '/../database/migrate_instruments.sql');
$migration->exec($sql);
$migration->exec($sql);
$migration->exec("INSERT INTO instruments (name, ownership_type, member_id) VALUES ('Horn', 'club', 1); DELETE FROM members WHERE id = 1");
$check($migration->query('SELECT member_id FROM instruments')->fetchColumn() === null, 'Migration wiederholbar; Mitgliedslöschung löst Zuordnung');