// WEKA Saunabus – Hilfsfunktionen für den Master-Betrieb
// 38400 Baud, 8 Datenbits + 9. Bit (1 = Steuerbyte, 0 = Datenbyte), 1 Stopbit.
// Das 9. Bit wird über das Paritätsbit erzeugt (je Byte ODD oder EVEN).
// Jedes Byte außer 0x80 wird vom Empfänger mit 0x06 quittiert.
#pragma once
#include "esphome.h"
#include "driver/uart.h"

namespace sbus {

// Ein Byte mit gewünschtem 9. Bit senden (Sender nur für dieses Byte an)
template <typename U, typename D>
inline void send_byte(U *u, D *de, uint8_t b, bool mark) {
  uart_port_t port = (uart_port_t) u->get_hw_serial_number();
  bool even_ones = (__builtin_popcount(b) % 2) == 0;
  uart_set_parity(port, (even_ones == mark) ? UART_PARITY_ODD : UART_PARITY_EVEN);
  de->turn_on();
  u->write_byte(b);
  // auf das Ende der Übertragung warten, aber höchstens 10 ms (nie endlos blockieren)
  uart_wait_tx_done(port, pdMS_TO_TICKS(10));
  de->turn_off();
}

// Auf ein Byte warten (Timeout in µs)
template <typename U>
inline bool wait_byte(U *u, uint32_t timeout_us, uint8_t *b) {
  uint32_t t = esphome::micros();
  while (esphome::micros() - t < timeout_us) {
    if (u->available() && u->read_byte(b)) return true;
  }
  esphome::App.feed_wdt();   // bei Zeitüberschreitung Watchdog bedienen
  return false;
}

template <typename U>
inline void restore(U *u) {
  uart_set_parity((uart_port_t) u->get_hw_serial_number(), UART_PARITY_ODD);
}

// Byte senden und ACK erwarten
template <typename U, typename D>
inline bool send_acked(U *u, D *de, uint8_t b, bool mark) {
  uint8_t r;
  send_byte(u, de, b, mark);
  return wait_byte(u, 20000, &r) && r == 0x06;
}

// Diagnose: Byte senden, Antwort zurückgeben (-1 = keine Antwort innerhalb 20 ms)
template <typename U, typename D>
inline int send_answer(U *u, D *de, uint8_t b, bool mark) {
  uint8_t r;
  send_byte(u, de, b, mark);
  if (!wait_byte(u, 20000, &r)) return -1;
  return r;
}

// Diagnose-Meldung, wenn ein Byte nicht mit 06 quittiert wurde
template <typename U>
inline void log_fehler(U *u, const char *art, uint8_t addr, uint8_t reg, int idx, uint8_t b, int r) {
  // was danach noch kommt (max. 6 Bytes in 3 ms), hilft bei der Deutung
  char rest[32]; int p = 0; uint8_t x;
  uint32_t t = esphome::micros();
  while (esphome::micros() - t < 3000 && p < 26) {
    if (u->available() && u->read_byte(&x)) p += snprintf(rest + p, sizeof(rest) - p, " %02X", x);
  }
  rest[p] = 0;
  if (r < 0)
    ESP_LOGW("bus", "%s %02X/%02X: Byte %d (%02X) keine Antwort%s%s", art, addr, reg, idx, b,
             p ? ", danach:" : "", rest);
  else
    ESP_LOGW("bus", "%s %02X/%02X: Byte %d (%02X) Antwort %02X statt 06%s%s%s", art, addr, reg, idx, b, r,
             r == b ? " (Echo des eigenen Bytes!)" : "", p ? ", danach:" : "", rest);
}

// Register schreiben: [addr 0C 02 reg 0F val 80]
template <typename U, typename D>
inline bool write_reg(U *u, D *de, uint8_t addr, uint8_t reg, uint8_t val) {
  uint8_t b;
  while (u->available()) u->read_byte(&b);
  const uint8_t seq[6] = {addr, 0x0C, 0x02, reg, 0x0F, val};
  const bool mk[6] = {true, true, false, false, true, false};
  bool ok = true;
  for (int i = 0; i < 6; i++) {
    int r = send_answer(u, de, seq[i], mk[i]);
    if (r != 0x06) { log_fehler(u, "Schreiben", addr, reg, i + 1, seq[i], r); ok = false; break; }
  }
  if (ok) send_byte(u, de, 0x80, true);
  restore(u);
  return ok;
}

// Register lesen: [addr 0C 02 reg 0E] -> Modul sendet Wert -> wir quittieren 06 -> [80]
// Rückgabe: Wert 0..255, oder -1 bei Fehler
template <typename U, typename D>
inline int read_reg(U *u, D *de, uint8_t addr, uint8_t reg) {
  uint8_t b;
  while (u->available()) u->read_byte(&b);
  const uint8_t seq[5] = {addr, 0x0C, 0x02, reg, 0x0E};
  const bool mk[5] = {true, true, false, false, true};
  bool ok = true;
  for (int i = 0; i < 5; i++) {
    int r = send_answer(u, de, seq[i], mk[i]);
    if (r != 0x06) { log_fehler(u, "Lesen", addr, reg, i + 1, seq[i], r); ok = false; break; }
  }
  int val = -1;
  if (ok) {
    if (wait_byte(u, 20000, &b)) {
      val = b;
      send_byte(u, de, 0x06, true);   // Wert quittieren
      send_byte(u, de, 0x80, true);   // Rahmenende
    } else {
      ESP_LOGW("bus", "Lesen %02X/%02X: kein Wert vom Modul", addr, reg);
    }
  }
  restore(u);
  return val;
}

}  // namespace sbus
