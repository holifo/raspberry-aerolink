<?php

namespace Lib;

use Config\Config;

class View {
  # render a template using twig
  public static function renderTemplate($template, $args = []) {
    static $twig = null;

    # i18n strings for the visitor's language (Lib\Lang)
    $lang = Lang::strings();

    if ($twig === null) {
      $loader = new \Twig\Loader\FilesystemLoader(dirname(__DIR__) . '/App/Views');
      $twig = new \Twig\Environment($loader);
      $twig->addGlobal('lang', $lang);
      $twig->addGlobal('lang_code', Lang::code());
      $twig->addGlobal('lang_locale', Lang::locale());
      $twig->addGlobal('lang_switch', Lang::SWITCHABLE);
      $twig->addGlobal('lang_dir', Lang::dir());
      # the station software's version (VERSION, copied next to the web panel by the install)
      $vf = dirname(__DIR__) . '/VERSION';
      $twig->addGlobal('aerolink_version', is_readable($vf) ? trim(file_get_contents($vf)) : '');
      # the update check's result (Lib\Update), for the footer's "update available" note
      $twig->addGlobal('aerolink_update', Update::status());
      # the project's public repository (code, issues, releases), linked from the footer and About
      $twig->addGlobal('aerolink_repo', 'https://github.com/holifo/raspberry-aerolink');
      # this page's full address, for the previews other sites show of a link to it; no search in it
      $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
      $twig->addGlobal('site_url', preg_match('/^[A-Za-z0-9.:\[\]-]+$/D', $host) ? (Security::https() ? 'https://' : 'http://') . $host : '');
      $twig->addGlobal('page_path', (string) parse_url('http://x' . ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
      $twig->addGlobal('csrf_token', Security::token());
      $twig->addGlobal('is_admin', Security::isAdmin());
      $twig->addGlobal('can_read', Security::canRead());     # the messages' text
      $twig->addGlobal('station', Station::status());        # the header's Listening / Paused / Fault
      # a message in plain words (Lib\Readable), for pages that may show its text
      $twig->addFunction(new \Twig\TwigFunction('readable', function ($m) use ($lang) { return Readable::of($m, $lang); }));
      # an aircraft from above, as an SVG path; '' for a type without a drawing (Lib\Silhouette)
      # a destination's city, else its code; '' for what is no code
      $twig->addFunction(new \Twig\TwigFunction('city', function ($icao) { return Airports::valid($icao) ? (Airports::city($icao) ?: $icao) : ''; }));
      $twig->addFunction(new \Twig\TwigFunction('silhouette_unknown', function () { return Silhouette::outline(); }));
      $twig->addFunction(new \Twig\TwigFunction('silhouette', function ($type) { return Silhouette::path($type); }));
      # asset('/assets/js/x.js') adds the file's modification time, so browsers fetch a
      # changed file after an update instead of using their cached copy
      $twig->addFunction(new \Twig\TwigFunction('asset', function ($path) {
        $mtime = @filemtime(dirname(__DIR__) . '/public' . $path);
        return $mtime ? $path . '?v=' . $mtime : $path;
      }));
    }

    echo $twig->render($template, $args);
  }
}

?>
