<?php

namespace Lib;

# Cities of the airports a station in the eastern Mediterranean hears most: ICAO code => city.
# A code that isn't here is shown as it is.
class Airports {
  const CITY = array(
    # Greece and Cyprus
    'LGAV' => 'Athens', 'LGTS' => 'Thessaloniki', 'LGIR' => 'Heraklion', 'LGRP' => 'Rhodes', 'LGKO' => 'Kos', 'LGKR' => 'Corfu',
    'LGSA' => 'Chania', 'LGSR' => 'Santorini', 'LGMK' => 'Mykonos', 'LGZA' => 'Zakynthos', 'LGKF' => 'Kefalonia', 'LGSM' => 'Samos',
    'LGMT' => 'Mytilene', 'LGHI' => 'Chios', 'LGKP' => 'Karpathos', 'LGKV' => 'Kavala', 'LGAL' => 'Alexandroupolis', 'LGIO' => 'Ioannina',
    'LGPZ' => 'Preveza', 'LGKL' => 'Kalamata', 'LGLM' => 'Lemnos', 'LGRX' => 'Araxos', 'LGSK' => 'Skiathos', 'LCLK' => 'Larnaca', 'LCPH' => 'Paphos',
    # Turkey and the Middle East
    'LTFM' => 'Istanbul', 'LTFJ' => 'Istanbul Sabiha Gokcen', 'LTAI' => 'Antalya', 'LTBJ' => 'Izmir', 'LTBS' => 'Dalaman', 'LTFE' => 'Bodrum',
    'LTAC' => 'Ankara', 'LLBG' => 'Tel Aviv', 'OLBA' => 'Beirut', 'OJAI' => 'Amman', 'OSDI' => 'Damascus', 'ORBI' => 'Baghdad', 'ORER' => 'Erbil',
    'OMDB' => 'Dubai', 'OMDW' => 'Dubai World Central', 'OMAA' => 'Abu Dhabi', 'OMSJ' => 'Sharjah', 'OTHH' => 'Doha', 'OBBI' => 'Bahrain',
    'OKKK' => 'Kuwait', 'OEJN' => 'Jeddah', 'OERK' => 'Riyadh', 'OEMA' => 'Medina', 'OEDF' => 'Dammam', 'OOMS' => 'Muscat', 'OIIE' => 'Tehran',
    # Africa
    'HECA' => 'Cairo', 'HESH' => 'Sharm el-Sheikh', 'HEGN' => 'Hurghada', 'DTTA' => 'Tunis', 'DAAG' => 'Algiers',
    'GMMN' => 'Casablanca', 'HAAB' => 'Addis Ababa', 'HKJK' => 'Nairobi', 'FAOR' => 'Johannesburg', 'DNMM' => 'Lagos',
    # Europe
    'LBSF' => 'Sofia', 'LBWN' => 'Varna', 'LBBG' => 'Burgas', 'LROP' => 'Bucharest', 'LRCL' => 'Cluj', 'LYBE' => 'Belgrade', 'LATI' => 'Tirana',
    'LWSK' => 'Skopje', 'LYPG' => 'Podgorica', 'LDZA' => 'Zagreb', 'LDSP' => 'Split', 'LDDU' => 'Dubrovnik', 'LJLJ' => 'Ljubljana', 'LMML' => 'Malta',
    'LIRF' => 'Rome Fiumicino', 'LIRA' => 'Rome Ciampino', 'LIMC' => 'Milan Malpensa', 'LIML' => 'Milan Linate', 'LIME' => 'Bergamo', 'LIPZ' => 'Venice',
    'LIPE' => 'Bologna', 'LIRN' => 'Naples', 'LICC' => 'Catania', 'LICJ' => 'Palermo', 'LIBD' => 'Bari', 'LIRP' => 'Pisa',
    'LEMD' => 'Madrid', 'LEBL' => 'Barcelona', 'LPPT' => 'Lisbon', 'LFPG' => 'Paris Charles de Gaulle', 'LFPO' => 'Paris Orly', 'LFMN' => 'Nice',
    'LFLL' => 'Lyon', 'LFML' => 'Marseille', 'LSZH' => 'Zurich', 'LSGG' => 'Geneva', 'LFSB' => 'Basel', 'LOWW' => 'Vienna', 'LOWS' => 'Salzburg',
    'EDDF' => 'Frankfurt', 'EDDM' => 'Munich', 'EDDB' => 'Berlin', 'EDDL' => 'Dusseldorf', 'EDDH' => 'Hamburg', 'EDDK' => 'Cologne Bonn',
    'EDDS' => 'Stuttgart', 'EDDN' => 'Nuremberg', 'EDDP' => 'Leipzig', 'EDDV' => 'Hanover', 'EHAM' => 'Amsterdam', 'EBBR' => 'Brussels', 'EBCI' => 'Charleroi',
    'ELLX' => 'Luxembourg', 'EGLL' => 'London Heathrow', 'EGKK' => 'London Gatwick', 'EGSS' => 'London Stansted', 'EGGW' => 'London Luton',
    'EGCC' => 'Manchester', 'EGBB' => 'Birmingham', 'EGPH' => 'Edinburgh', 'EGGD' => 'Bristol', 'EIDW' => 'Dublin', 'EKCH' => 'Copenhagen',
    'ESSA' => 'Stockholm Arlanda', 'ENGM' => 'Oslo', 'EFHK' => 'Helsinki', 'EVRA' => 'Riga', 'EYVI' => 'Vilnius', 'EETN' => 'Tallinn',
    'EPWA' => 'Warsaw', 'EPKK' => 'Krakow', 'EPKT' => 'Katowice', 'LKPR' => 'Prague', 'LZIB' => 'Bratislava', 'LHBP' => 'Budapest',
    'LUKK' => 'Chisinau', 'UKBB' => 'Kyiv Boryspil', 'UGTB' => 'Tbilisi', 'UDYZ' => 'Yerevan', 'UBBB' => 'Baku', 'UUEE' => 'Moscow Sheremetyevo',
    'UUDD' => 'Moscow Domodedovo', 'UUWW' => 'Moscow Vnukovo', 'ULLI' => 'Saint Petersburg',
    # farther
    'KJFK' => 'New York', 'KEWR' => 'Newark', 'KORD' => 'Chicago', 'KATL' => 'Atlanta', 'KPHL' => 'Philadelphia', 'KIAD' => 'Washington Dulles',
    'KLAX' => 'Los Angeles', 'CYYZ' => 'Toronto', 'CYUL' => 'Montreal', 'VIDP' => 'Delhi', 'VABB' => 'Mumbai', 'OPKC' => 'Karachi', 'VTBS' => 'Bangkok',
    'WSSS' => 'Singapore', 'VHHH' => 'Hong Kong', 'ZBAA' => 'Beijing', 'ZSPD' => 'Shanghai',
    # named after a small town in the list below
    'EPMO' => 'Warsaw Modlin', 'EDDG' => 'Munster', 'LIPX' => 'Verona', 'LFPB' => 'Paris Le Bourget', 'EBOS' => 'Ostend',
    'HESX' => 'Cairo Sphinx', 'HLLB' => 'Benghazi', 'LTDB' => 'Adana Cukurova', 'LCEN' => 'Ercan',
  );

  # every other airport with a town to its name (icao_cities.php). Not for telling whether four letters in a
  # message are an airport: with thousands of codes, words are too
  private static function more() {
    static $list = null;
    return $list ?? ($list = include __DIR__ . '/icao_cities.php');
  }

  # is it a code at all? Some flights send dots
  public static function valid($icao) { return (bool) preg_match('/^[A-Z]{4}$/D', (string) $icao); }

  # its city, '' when it isn't known
  public static function city($icao) {
    return self::CITY[$icao] ?? self::more()[$icao] ?? '';
  }

  public static function name($icao) {
    $city = self::city($icao);
    return $city === '' ? $icao : $city . ' (' . $icao . ')';
  }

  # the codes of the airports whose city has this in its name
  public static function search($q) {
    $has = function ($city) use ($q) { return stripos($city, $q) !== false; };
    return array_keys(array_filter(self::CITY, $has) + array_filter(self::more(), $has));
  }
}
