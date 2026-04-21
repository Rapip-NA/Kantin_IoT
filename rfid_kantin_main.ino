#include <Wire.h>
#include <Adafruit_PN532.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>

// ============================================================
// KONFIGURASI — sesuaikan ini
// ============================================================
const char* WIFI_SSID     = "NAMA WIFI";
const char* WIFI_PASSWORD = "PASSWORD WIFI";

// IP laptop kamu di jaringan WiFi (bukan 127.0.0.1)
// Cek dengan: ipconfig (Windows) atau ifconfig (Mac/Linux)
const char* API_BASE_URL  = "http://[IP_ADDRESS]/api";
const char* API_KEY       = "rfid-kantin-secret";
const char* DEVICE_ID     = "kantin-01";

// ============================================================
// INIT
// ============================================================
Adafruit_PN532 nfc(21, 22);

unsigned long lastTapTime = 0;
const unsigned long TAP_COOLDOWN = 3000;

void setup() {
  Serial.begin(115200);
  delay(500);
  Serial.println("\n=== RFID Kantin Starting ===");

  // Init PN532
  Wire.begin(21, 22);
  nfc.begin();

  uint32_t versiondata = nfc.getFirmwareVersion();
  if (!versiondata) {
    Serial.println("[ERROR] PN532 tidak ditemukan!");
    while (1) delay(1000);
  }
  Serial.println("[OK] PN532 ditemukan.");
  nfc.SAMConfig();

  // Koneksi WiFi
  connectWiFi();

  Serial.println("[READY] Tempelkan kartu RFID...");
}

void loop() {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[WARN] WiFi putus, reconnecting...");
    connectWiFi();
    return;
  }

  uint8_t uid[7];
  uint8_t uidLength;

  bool found = nfc.readPassiveTargetID(PN532_MIFARE_ISO14443A, uid, &uidLength, 200);

  if (found) {
    unsigned long now = millis();
    if (now - lastTapTime < TAP_COOLDOWN) return;
    lastTapTime = now;

    // Build UID string
    String uidStr = "";
    for (uint8_t i = 0; i < uidLength; i++) {
      if (uid[i] < 0x10) uidStr += "0";
      uidStr += String(uid[i], HEX);
    }
    uidStr.toUpperCase();

    Serial.println("[TAP] UID: " + uidStr);
    sendTap(uidStr);
  }
}

// ============================================================
// KIRIM TAP KE LARAVEL
// ============================================================
void sendTap(String uid) {
  HTTPClient http;
  String url = String(API_BASE_URL) + "/tap";

  http.begin(url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-API-Key", API_KEY);
  http.setTimeout(5000);

  StaticJsonDocument<128> doc;
  doc["uid"]       = uid;
  doc["device_id"] = DEVICE_ID;

  String body;
  serializeJson(doc, body);

  int code = http.POST(body);
  Serial.print("[HTTP] Status: ");
  Serial.println(code);

  if (code > 0) {
    String res = http.getString();
    Serial.println("[HTTP] Response: " + res);
  } else {
    Serial.println("[HTTP] Gagal: " + http.errorToString(code));
  }

  http.end();
}

// ============================================================
// WIFI
// ============================================================
void connectWiFi() {
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  Serial.print("[WiFi] Connecting");
  int tries = 0;
  while (WiFi.status() != WL_CONNECTED && tries < 30) {
    delay(500);
    Serial.print(".");
    tries++;
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\n[WiFi] Connected: " + WiFi.localIP().toString());
  } else {
    Serial.println("\n[WiFi] GAGAL. Cek SSID/password.");
  }
}
