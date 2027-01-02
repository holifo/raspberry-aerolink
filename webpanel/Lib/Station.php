<?php

namespace Lib;

use Config\Config;

# What the listening service is doing (LIVE_PATH/status.json, written every few seconds).
class Station {
  const REASONS = array('meteor', 'downlink', 'scan');

  private static function read() {
    static $s = null;
    if ($s === null) {
      $s = json_decode((string) @file_get_contents(Config::LIVE_PATH . '/status.json'), true);
      if (!is_array($s) || !is_int($s['updated'] ?? null) || !is_string($s['state'] ?? null)) { $s = array(); }
    }
    return $s;
  }

  private static function until($t) {
    return is_numeric($t) ? date('H:i', (int) ceil($t / 60) * 60) : '';
  }

  # for everyone: what each RTL-SDR is doing; why one failed is the admin's (faults())
  public static function receivers() {
    $s = self::read();
    if (self::status()['state'] === 'off') { return array(array('link' => 'vdl2', 'state' => 'off', 'reason' => '', 'until' => '')); }
    $out = array();
    foreach (is_array($s['receivers'] ?? null) ? $s['receivers'] : array() as $r) {
      $state = in_array($r['state'] ?? '', ['listening', 'paused', 'fault'], true) ? $r['state'] : 'off';
      $paused = $state === 'paused';
      $out[] = array('link' => ($r['link'] ?? '') === 'acars' ? 'acars' : 'vdl2', 'state' => $state,
                     'reason' => $paused && in_array($r['reason'] ?? '', self::REASONS, true) ? $r['reason'] : '',
                     'until' => $paused ? self::until($r['until'] ?? null) : '');
    }
    return $out;
  }

  # the last minutes' levels, channel by channel (signal.json): nothing in it says who sent what
  public static function signal() {
    $s = json_decode((string) @file_get_contents(Config::LIVE_PATH . '/signal.json'), true);
    return is_array($s['channels'] ?? null) ? $s['channels'] : array();
  }

  # for the admin: does the gain fit (clipping and level measured in the samples), and for how many minutes
  # has it listened without hearing anything? 'high', 'low', 'ok' or '' when it can't be said
  const CLIPPED = 1000;      # millionths of the samples at the end of the scale
  const LEVEL = 1200;        # thousandths of a step: below, weak signals fall between two steps

  public static function checks() {
    $out = array();
    foreach (is_array(self::read()['receivers'] ?? null) ? self::read()['receivers'] : array() as $r) {
      $link = ($r['link'] ?? '') === 'acars' ? 'acars' : 'vdl2';
      $raw = (string) @file_get_contents(Config::SPECTRUM_PATH . '/spectrum-' . $link . '.bin', false, null, 0, 64);
      $h = strlen($raw) === 64 && substr($raw, 0, 4) === 'AL1S' ? unpack('Pseq/Pms/Vclipped/Vlevel', $raw, 24) : null;
      $on = $h && $h['seq'] >= 10 && $h['level'] > 0 && microtime(true) * 1000 - $h['ms'] < 5000;
      $quiet = is_int($r['quiet'] ?? null) && ($r['state'] ?? '') === 'listening' ? intdiv($r['quiet'], 60) : 0;
      $out[$link] = array('gain' => !$on ? '' : ($h['clipped'] > self::CLIPPED ? 'high' : ($h['level'] < self::LEVEL ? 'low' : 'ok')),
                          'clipped' => $on ? round($h['clipped'] / 10000, 2) : null, 'quiet' => $quiet >= 120 ? $quiet : 0);
    }
    return $out;
  }

  # a receiver's live spectrum (native/spectrum.c says how the file is laid out): the rows after the one
  # the page has, oldest first; null when there is none. Levels only: nothing of what was sent.
  public static function spectrum($link, $after) {
    $raw = (string) @file_get_contents(Config::SPECTRUM_PATH . '/spectrum-' . $link . '.bin');
    if (strlen($raw) < 64 || substr($raw, 0, 4) !== 'AL1S') { return null; }
    $h = unpack('Vbins/Vring/Vrate/Pcentre/Pseq/Pms', $raw, 4);
    if ($h['bins'] < 1 || $h['bins'] > 4096 || $h['ring'] < 1 || $h['ring'] > 600 || $h['rate'] < 1 || strlen($raw) !== 64 + $h['bins'] * $h['ring']) { return null; }
    if ($after > $h['seq']) { $after = 0; }          # the decoder started again
    $rows = '';
    for ($i = max($after, $h['seq'] - $h['ring']); $i < $h['seq']; $i++) { $rows .= substr($raw, 64 + $i % $h['ring'] * $h['bins'], $h['bins']); }
    $channels = array();
    foreach (is_array(self::read()['receivers'] ?? null) ? self::read()['receivers'] : array() as $r) {
      if (($r['link'] ?? '') === $link && is_array($r['channels'] ?? null)) { $channels = $r['channels']; }
    }
    return array('link' => $link, 'bins' => $h['bins'], 'rate' => $h['rate'], 'centre' => $h['centre'], 'seq' => $h['seq'],
                 'live' => microtime(true) * 1000 - $h['ms'] < 5000, 'channels' => $channels, 'rows' => base64_encode($rows));
  }

  # the service has written nothing for a minute: it isn't running (just after a start it has, but has no state yet)
  public static function stale() {
    return time() - (self::read()['updated'] ?? 0) > 60;
  }

  # for everyone: state (listening, paused, fault, off), why it is paused, until when
  public static function status() {
    $s = self::read();
    $state = $s['state'] ?? 'off';
    if (!in_array($state, ['listening', 'paused', 'fault'], true) || time() - ($s['updated'] ?? 0) > 60) { $state = 'off'; }
    $until = $s['until'] ?? null;
    return array(
      'state' => $state,
      'reason' => $state === 'paused' && in_array($s['reason'] ?? '', self::REASONS, true) ? $s['reason'] : '',
      'until' => $state === 'paused' ? self::until($until) : '',
      'last' => is_int($s['last_message'] ?? null) ? $s['last_message'] : null);
  }

  # for the admin: the receiver and what went wrong
  public static function details() {
    $s = self::read();
    $faults = $all = array();
    foreach (is_array($s['receivers'] ?? null) ? $s['receivers'] : array() as $r) {
      if (($r['state'] ?? '') === 'fault') { $faults[$r['link'] === 'acars' ? 'ACARS' : 'VDL2'] = (string) ($r['reason'] ?? ''); }
      $all[] = array('link' => ($r['link'] ?? '') === 'acars' ? 'acars' : 'vdl2', 'state' => self::status()['state'] === 'off' ? 'off' : (string) ($r['state'] ?? ''),
                     'serial' => (string) ($r['serial'] ?? ''));
    }
    return array('serial' => (string) ($s['serial'] ?? ''), 'faults' => $faults, 'receivers' => $all);
  }
}
