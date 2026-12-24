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
    $faults = array();
    foreach (is_array($s['receivers'] ?? null) ? $s['receivers'] : array() as $r) {
      if (($r['state'] ?? '') === 'fault') { $faults[$r['link'] === 'acars' ? 'ACARS' : 'VDL2'] = (string) ($r['reason'] ?? ''); }
    }
    return array('serial' => (string) ($s['serial'] ?? ''), 'faults' => $faults);
  }
}
