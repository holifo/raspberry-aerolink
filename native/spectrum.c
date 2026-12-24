/* The live spectrum: loaded into dumpvdl2 and acarsdec with LD_PRELOAD (scripts/aerolink/listener.py).
 *
 * It stands in front of librtlsdr's rtlsdr_read_async(), passes every block of samples to the decoder
 * first, unchanged, then adds it to a spectrum of its own. The decoder still opens, sets and closes the
 * RTL-SDR itself, so nothing changes in how the receiver is shared with the satellite projects.
 *
 * AL1_SPECTRUM names the file it writes, twice a second one row; without it, it does nothing:
 *   64 bytes: "AL1S", bins, rows in the ring, sample rate (u32), centre Hz, rows written so far, time of
 *             the last one in ms (u64), samples at the end of the scale in millionths and the level in
 *             thousandths of a step (u32, about the last 30 s), little-endian as on every computer this runs on
 *   ring x bins bytes: a level each, in half dB above -120 dB (0 dB = the receiver's full scale)
 * A row holds each bin's strongest 8 ms, so that a message of 20 ms shows. */
#define _GNU_SOURCE
#include <dlfcn.h>
#include <fcntl.h>
#include <math.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/stat.h>
#include <time.h>
#include <unistd.h>

#define BINS 1024
#define BITS 10
#define RING 120

typedef void (*block_cb)(unsigned char *, uint32_t, void *);
typedef int (*read_fn)(void *, block_cb, void *, uint32_t, uint32_t);
typedef uint32_t (*get_fn)(void *);

struct head { char magic[4]; uint32_t bins, ring, rate; uint64_t centre, seq, ms; uint32_t clipped, level; uint8_t pad[16]; };

static block_cb decoder;
static int fd = -1;
static struct head head;
static float window[BINS], cosine[BINS / 2], sine[BINS / 2], re[BINS], im[BINS], sum[BINS], peak[BINS], scale;
static uint16_t order[BINS];
static uint32_t fill, summed, slice, done, row_len;
static uint32_t ends, counted;               /* this row's values of 0 or 255, and its samples */
static int64_t sum_i, sum_q, square;
static double avg_ends, avg_power;

static void fft(void) {
  for (uint32_t size = 2, step = BINS / 2; size <= BINS; size *= 2, step /= 2) {
    uint32_t half = size / 2;
    for (uint32_t at = 0; at < BINS; at += size) {
      for (uint32_t k = 0; k < half; k++) {
        uint32_t a = at + k, b = a + half;
        float c = cosine[k * step], s = sine[k * step];
        float x = re[b] * c + im[b] * s, y = im[b] * c - re[b] * s;
        re[b] = re[a] - x; im[b] = im[a] - y;
        re[a] += x; im[a] += y;
      }
    }
  }
}

/* how well the gain fits: too many samples at the end of the scale, or hardly a step used */
static void measure(void) {
  double n = counted, i = sum_i / n, q = sum_q / n;
  double power = (square / n - i * i - q * q) / 2, part = ends / (2 * n), k = head.seq < 60 ? 1.0 / (head.seq + 1) : 1.0 / 60;
  avg_ends += (part - avg_ends) * k;
  avg_power += (power - avg_power) * k;
  head.clipped = (uint32_t)(avg_ends * 1e6);
  head.level = avg_power > 0 ? (uint32_t)(sqrt(avg_power) * 1000) : 0;
  ends = counted = 0;
  sum_i = sum_q = square = 0;
}

static void write_row(void) {
  uint8_t row[BINS];
  measure();
  /* the receiver hears itself in the middle: take the neighbours there */
  peak[0] = peak[1] = peak[BINS - 1] = (peak[2] + peak[BINS - 2]) / 2;
  for (uint32_t i = 0; i < BINS; i++) {
    float v = (10 * log10f(peak[(i + BINS / 2) % BINS] * scale + 1e-20f) + 120) * 2;
    row[i] = v < 0 ? 0 : v > 255 ? 255 : (uint8_t)(v + 0.5f);
  }
  struct timespec now;
  clock_gettime(CLOCK_REALTIME, &now);
  if (pwrite(fd, row, BINS, sizeof head + (off_t)(head.seq % RING) * BINS) != BINS) { return; }
  head.seq++;
  head.ms = (uint64_t)now.tv_sec * 1000 + now.tv_nsec / 1000000;
  if (pwrite(fd, &head, sizeof head, 0) != sizeof head) { return; }
}

static void add(const unsigned char *b, uint32_t len) {
  for (uint32_t i = 0; i + 1 < len; i += 2) {
    int x = b[i], y = b[i + 1];
    ends += (x == 0 || x == 255) + (y == 0 || y == 255);
    sum_i += x; sum_q += y; square += x * x + y * y; counted++;
    uint32_t to = order[fill];
    re[to] = (b[i] - 127.5f) * window[fill];
    im[to] = (b[i + 1] - 127.5f) * window[fill];
    if (++fill < BINS) { continue; }
    fill = 0;
    fft();
    for (uint32_t k = 0; k < BINS; k++) { sum[k] += re[k] * re[k] + im[k] * im[k]; }
    done += BINS;
    if (++summed == slice || done >= row_len) {
      for (uint32_t k = 0; k < BINS; k++) {
        float v = sum[k] / summed;
        if (v > peak[k]) { peak[k] = v; }
        sum[k] = 0;
      }
      summed = 0;
    }
    if (done >= row_len) {
      write_row();
      memset(peak, 0, sizeof peak);
      done = 0;
    }
  }
}

static void block(unsigned char *b, uint32_t len, void *ctx) {
  decoder(b, len, ctx);
  if (fd >= 0) { add(b, len); }
}

static void start(void *dev, const char *path) {
  get_fn rate = (get_fn)dlsym(RTLD_DEFAULT, "rtlsdr_get_sample_rate"), centre = (get_fn)dlsym(RTLD_DEFAULT, "rtlsdr_get_center_freq");
  if (!rate || !centre || !(head.rate = rate(dev))) { return; }
  char tmp[512];
  if (snprintf(tmp, sizeof tmp, "%s.new", path) >= (int)sizeof tmp) { return; }
  unlink(tmp);
  int f = open(tmp, O_RDWR | O_CREAT | O_EXCL | O_CLOEXEC, 0644);
  if (f < 0) { return; }
  memcpy(head.magic, "AL1S", 4);
  head.bins = BINS; head.ring = RING; head.centre = centre(dev);
  float gain = 0;
  for (uint32_t i = 0; i < BINS; i++) {
    window[i] = 0.5f - 0.5f * cosf(2 * (float)M_PI * i / BINS);
    gain += window[i];
    order[i] = 0;
    for (int b = 0; b < BITS; b++) { if (i >> b & 1) { order[i] |= 1 << (BITS - 1 - b); } }
  }
  for (uint32_t i = 0; i < BINS / 2; i++) { cosine[i] = cosf(2 * (float)M_PI * i / BINS); sine[i] = sinf(2 * (float)M_PI * i / BINS); }
  scale = 1 / (gain * gain * 127.5f * 127.5f);
  slice = head.rate / BINS / 125 ? head.rate / BINS / 125 : 1;
  row_len = head.rate / 2;
  if (fchmod(f, 0644) || ftruncate(f, sizeof head + RING * BINS) || pwrite(f, &head, sizeof head, 0) != sizeof head || rename(tmp, path)) {
    unlink(tmp);
    close(f);
    return;
  }
  fd = f;
}

int rtlsdr_read_async(void *dev, block_cb cb, void *ctx, uint32_t count, uint32_t len) {
  read_fn real = (read_fn)dlsym(RTLD_NEXT, "rtlsdr_read_async");
  const char *path = getenv("AL1_SPECTRUM");
  if (!real) { return -1; }
  if (!cb || !path || !*path) { return real(dev, cb, ctx, count, len); }
  start(dev, path);
  decoder = cb;
  return real(dev, block, ctx, count, len);
}
