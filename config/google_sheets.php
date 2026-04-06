<?php
// config/google_sheets.php
// Integrasi Google Sheets API

require_once __DIR__ . '/../vendor/autoload.php';

use Google\Client;
use Google\Service\Sheets;

class GoogleSheetsIntegration {
    private $client;
    private $service;
    private $spreadsheetId;
    
    public function __construct() {
        // Ganti dengan Spreadsheet ID kamu
        $this->spreadsheetId = 'YOUR_GOOGLE_SHEET_ID_HERE';
        $this->initClient();
    }
    
    private function initClient() {
        $this->client = new Client();
        $this->client->setApplicationName('Pengaduan Sekolah');
        $this->client->setScopes([Sheets::SPREADSHEETS]);
        $this->client->setAccessType('offline');
        
        // Path ke credentials.json (download dari Google Cloud Console)
        $this->client->setAuthConfig(__DIR__ . '/credentials.json');
        $this->service = new Sheets($this->client);
    }
    
    // Export data aspirasi ke Google Sheets
    public function exportToSheets($data) {
        try {
            $range = 'Sheet1!A1';
            $values = [];
            
            // Header
            $values[] = ['ID', 'Nama Siswa', 'Kategori', 'Judul', 'Deskripsi', 'Status', 'Tanggal'];
            
            // Data
            foreach ($data as $row) {
                $values[] = [
                    $row['id'],
                    $row['fullname'],
                    $row['kategori'],
                    $row['judul'],
                    $row['deskripsi'],
                    $row['status'],
                    $row['created_at']
                ];
            }
            
            $body = new Google_Service_Sheets_ValueRange([
                'values' => $values
            ]);
            
            $params = ['valueInputOption' => 'RAW'];
            $this->service->spreadsheets_values->update(
                $this->spreadsheetId,
                $range,
                $body,
                $params
            );
            
            return true;
        } catch (Exception $e) {
            error_log("Google Sheets Error: " . $e->getMessage());
            return false;
        }
    }
    
    // Get data dari Google Sheets
    public function getFromSheets() {
        try {
            $range = 'Sheet1!A:G';
            $response = $this->service->spreadsheets_values->get($this->spreadsheetId, $range);
            return $response->getValues();
        } catch (Exception $e) {
            error_log("Google Sheets Read Error: " . $e->getMessage());
            return null;
        }
    }
}
?>