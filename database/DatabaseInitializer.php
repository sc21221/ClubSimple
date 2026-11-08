<?php

declare(strict_types=1);

namespace Clubmanager\Database;

use PDO;
use Clubmanager\Core\Logger;
use RuntimeException;

/**
 * Database Schema Initializer & Seeder
 *
 * Automatically provisions database tables for MariaDB/MySQL
 * and seeds realistic demonstration data for "Musikverein Denkendorf".
 *
 * @package Clubmanager\Database
 * @author  Reinhard Schiessl
 */
class DatabaseInitializer
{
    /**
     * Run schema creation and seed data.
     *
     * @param PDO $pdo
     * @param string $driver
     * @return void
     */
    public static function initialize(PDO $pdo, string $driver = 'mysql'): void
    {
        if ($driver !== 'mysql' || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Only the mysql database driver is supported.');
        }
        Logger::info("Initializing database schema for driver: {$driver}");

        static::createMysqlSchema($pdo);

        static::seedData($pdo);
        Logger::info("Database schema and seed data created successfully.");
    }

    /**
     * Create MySQL schema from SQL script.
     *
     * @param PDO $pdo
     * @return void
     */
    protected static function createMysqlSchema(PDO $pdo): void
    {
        $sqlPath = __DIR__ . '/schema.sql';
        if (file_exists($sqlPath)) {
            $sql = file_get_contents($sqlPath);
            $pdo->exec($sql);
        }
    }

    /**
     * Seed initial club data, user credentials, and sample members.
     *
     * @param PDO $pdo
     * @return void
     */
    public static function seedData(PDO $pdo): void
    {
        // Check if users already seeded
        $stmt = $pdo->query("SELECT COUNT(*) FROM `users`");
        if ($stmt && (int)$stmt->fetchColumn() > 0) {
            return; // Already seeded
        }

        // 1. Seed Club Master Data
        $clubStmt = $pdo->prepare("
            INSERT INTO `clubs` (`Id`, `name`, `name2`, `boss`, `street`, `zip`, `city`, `country`, `email`, `phone`, `bank_name`, `bank_creditor_id`, `bank_bic`, `bank_iban`)
            VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $clubStmt->execute([
            'Musikverein Denkendorf e.V.',
            'Tradition & Moderne Blasmusik',
            'Reinhard Schiessl',
            'Wassertal 3b',
            '85095',
            'Denkendorf',
            'Deutschland',
            'info@musikverein-denkendorf.de',
            '+49 8466 ',
            'Raiba Ingolstadt',
            'DE98ZZZ09999999999',
            'BYLADEMxxx',
            'DE02611500200000123456',
        ]);

        // 2. Seed Users (admin: admin / treasurer: kasse)
        $adminPasswordHash = password_hash('admin', PASSWORD_DEFAULT);
        $treasurerPasswordHash = password_hash('kasse', PASSWORD_DEFAULT);
        $now = date('Y-m-d H:i:s');

        $userStmt = $pdo->prepare("
            INSERT INTO `users` (`name`, `email`, `password`, `phone`, `admin`, `role`, `locale`, `club_id`, `created_at`, `updated_at`)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
        ");
        $userStmt->execute(['Reinhard Schiessl (Admin)', 'admin@musikverein-denkendorf.de', $adminPasswordHash, '+49 711 3456781', 1, 'admin', 'de', $now, $now]);
        $userStmt->execute(['Kassenwart Denkendorf', 'kasse@musikverein-denkendorf.de', $treasurerPasswordHash, '+49 711 3456782', 0, 'treasurer', 'de', $now, $now]);

        // 3. Seed Fee Classes
        $feeClassStmt = $pdo->prepare("
            INSERT INTO `fee_classes` (`name`, `description`, `base_amount`, `currency`, `billing_cycle`, `is_active`, `min_age`, `max_age`)
            VALUES (?, ?, ?, 'EUR', 'Jährlich', 1, ?, ?)
        ");
        $feeClasses = [
            ['Jugend / Schüler', 'Kinder & Jugendliche in musikalischer Ausbildung', 36.00, 0, 17],
            ['Erwachsene (Aktiv)', 'Aktive Musikerinnen und Musiker ab 18 Jahren', 84.00, 18, 64],
            ['Senioren (Aktiv)', 'Aktive Musikerinnen und Musiker ab 65 Jahren', 60.00, 65, 999],
            ['Fördermitglied', 'Passive Förderer und Freunde der Blasmusik', 40.00, 0, 999],
            ['Ehrenmitglied', 'Beitragsfreie Ehrenmitglieder für besondere Verdienste', 0.00, 0, 999],
        ];

        foreach ($feeClasses as $fc) {
            $feeClassStmt->execute($fc);
        }

        // 4. Seed Realistic Sample Members
        $memberStmt = $pdo->prepare("
            INSERT INTO `members` (
                `club_id`, `salutation`, `sex`, `first_name`, `last_name`, `email`, `phone`, 
                `membership_type`, `status`, `invoice_marker`, `street`, `zip`, `city`, `country`, 
                `join_date`, `leave_date`, `birth_date`, `bank_name`, `bank_bic`, `bank_iban`, `bank_holder`
            ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Deutschland', ?, NULL, ?, ?, ?, ?, ?)
        ");

        $members = [
            // 1. Young adult who just turned 18 (eligible for age recategorization from Jugend to Erwachsene!)
            [
                'Herr', 'Männlich', 'Lukas', 'Bauer', 'lukas.bauer@example.de', '+49 171 1122334',
                'Vollmitglied', 'Aktiv', 0, 'Albstraße 5', '73770', 'Denkendorf',
                '2018-04-01', date('Y-m-d', strtotime('-18 years -1 month')),
                'Raiba Bayern MItte', 'ESSLDE66XXX', 'DE21611500200000000101', 'Lukas Bauer',
            ],
            // 2. Child member (Jugend)
            [
                'Herr', 'Männlich', 'Felix', 'Müller', 'eltern.mueller@example.de', '+49 711 987654',
                'Jugendmitglied', 'Aktiv', 0, 'Brunnenweg 3', '73770', 'Denkendorf',
                '2021-09-01', date('Y-m-d', strtotime('-12 years -2 months')),
                'Sparkasse Eichstätt', 'GENODE61VBM', 'DE44611600760000000202', 'Martin Müller',
            ],
            // 3. Active Adult Musician (turning 50 soon - milestone birthday!)
            [
                'Frau', 'Weiblich', 'Sabine', 'Wagner', 'sabine.wagner@example.de', '+49 172 3344556',
                'Vollmitglied', 'Aktiv', 0, 'Kirchstraße 14', '73770', 'Denkendorf',
                '2000-01-15', date('Y', strtotime('-50 years')) . '-' . date('m', strtotime('+20 days')) . '-' . date('d', strtotime('+20 days')),
                'Raiba Bayern MItte', 'ESSLDE66XXX', 'DE68611500200000000303', 'Sabine Wagner',
            ],
            // 4. Senior Musician (25-year club anniversary milestone!)
            [
                'Herr', 'Männlich', 'Hans', 'Schneider', 'hans.schneider@example.de', '+49 711 341234',
                'Vollmitglied', 'Aktiv', 0, 'Kelterweg 8', '73770', 'Denkendorf',
                date('Y', strtotime('-25 years')) . '-05-10', '1955-08-14',
                'Audi-Bank Ingolstadt', 'SOLADEST600', 'DE89600501010000000404', 'Hans Schneider',
            ],
            // 5. Supporting Member (Fördermitglied, turning 70 milestone birthday!)
            [
                'Herr', 'Männlich', 'Wilhelm', 'Fischer', 'wilhelm.fischer@example.de', '+49 711 345099',
                'Fördermitglied', 'Aktiv', 0, 'Rosenweg 2', '73770', 'Denkendorf',
                '1985-03-20', date('Y', strtotime('-70 years')) . '-' . date('m', strtotime('+35 days')) . '-' . date('d', strtotime('+35 days')),
                'Raiba Bayern MItte', 'ESSLDE66XXX', 'DE12611500200000000505', 'Wilhelm Fischer',
            ],
            // 6. Honorary Member (Ehrenmitglied, 50 years membership milestone!)
            [
                'Herr', 'Männlich', 'Ernst', 'Zimmermann', 'ernst.zimmermann@example.de', '+49 711 342211',
                'Ehrenmitglied', 'Aktiv', 0, 'Schlossplatz 4', '73770', 'Denkendorf',
                date('Y', strtotime('-50 years')) . '-06-01', '1942-03-12',
                'Raiba Bayern MItte', 'ESSLDE66XXX', 'DE35611500200000000606', 'Ernst Zimmermann',
            ],
            // 7. Member with Invoice Marker (no direct debit)
            [
                'Frau', 'Weiblich', 'Petra', 'Koch', 'petra.koch@example.de', '+49 173 5566778',
                'Fördermitglied', 'Aktiv', 1, 'Gartenstraße 19', '73770', 'Denkendorf',
                '2015-11-01', '1982-10-05',
                'Commerzbank', 'COBADEFFXXX', 'DE57370800400000000707', 'Petra Koch',
            ],
            // 8. Inactive / Archived member
            [
                'Herr', 'Männlich', 'Thomas', 'Braun', 'thomas.braun@example.de', '+49 176 8899001',
                'Vollmitglied', 'Inaktiv', 0, 'Goethestraße 21', '73770', 'Denkendorf',
                '2010-01-01', '1990-12-15',
                'Raiba Bayern MItte', 'ESSLDE66XXX', 'DE79611500200000000808', 'Thomas Braun',
            ],
        ];

        foreach ($members as $m) {
            $memberStmt->execute($m);
        }

        // 5. Seed Member Fee Class Assignments
        // Member 1 (Lukas Bauer - is 18, but currently assigned to Jugend fee_class 1! Perfect test for automated recategorization)
        $mfcStmt = $pdo->prepare("
            INSERT INTO `member_fee_classes` (`member_id`, `fee_class_id`, `custom_amount`, `start_date`, `end_date`, `is_active`)
            VALUES (?, ?, ?, ?, NULL, 1)
        ");

        $mfcStmt->execute([1, 1, null, '2018-04-01']); // Lukas: assigned to Jugend (1)
        $mfcStmt->execute([2, 1, null, '2021-09-01']); // Felix: Jugend (1)
        $mfcStmt->execute([3, 2, null, '2000-01-15']); // Sabine: Erwachsene (2)
        $mfcStmt->execute([4, 3, null, '2020-01-01']); // Hans: Senioren (3)
        $mfcStmt->execute([5, 4, null, '1985-03-20']); // Wilhelm: Fördermitglied (4)
        $mfcStmt->execute([6, 5, null, '2015-01-01']); // Ernst: Ehrenmitglied (5)
        $mfcStmt->execute([7, 4, 50.00, '2015-11-01']); // Petra: Fördermitglied with custom €50 amount
    }
}
