<?php

namespace Lib;

# An aircraft from above, nose up, drawn from its length and span and where its kind has the wings
# and engines. Our own drawings: no picture set is used. A type that isn't here is not drawn.
class Silhouette {
  # the kinds the flights list can be filtered by (texts ak_*)
  const KINDS = array('narrow', 'wide', 'four', 'rear', 'biz', 'prop', 'light', 'heli', 'mil');
  # (a military jet: also its WINGS)
  # ICAO type, length and span (a helicopter: its rotor) in metres, and the body's width when it isn't its kind's
  const TYPES = array(
    'narrow' => 'A318 31.4 34.1;A319 33.8 35.8;A320 37.6 35.8;A321 44.5 35.8;A19N 33.8 35.8;A20N 37.6 35.8;A21N 44.5 35.8;B37M 35.6 35.9;B38M 39.5 35.9;B39M 42.2 35.9;B3XM 43.8 35.9
      B731 28.6 28.3;B732 30.5 28.3;B733 33.4 28.9;B734 36.4 28.9;B735 31 28.9;B736 31.2 34.3;B737 33.6 35.8;B738 39.5 35.8;B739 42.1 35.8;B752 47.3 38;B753 54.4 38
      BCS1 35 35.1 3.5;BCS3 38.7 35.1 3.5;E170 29.9 26 3;E75S 31.7 26 3;E75L 31.7 28.7 3;E190 36.2 28.7 3;E195 38.7 28.7 3;E290 36.2 33.7 3;E295 41.5 35.1 3;SU95 29.9 27.8 3.4;C919 38.9 35.8
      P8 39.5 37.6;E737 33.6 35.8;MC23 42.2 35.9;T204 46.1 41.8;E390 35.2 35.1 3.4;A148 29.1 28.9 3.4;A158 34.4 28.6 3.4;J328 21.3 21 2.2',
    'wide' => 'A306 54.1 44.8;A30B 54.1 44.8;A310 46.7 43.9;A332 58.8 60.3;A333 63.7 60.3;A338 58.8 64;A339 63.7 64;A359 66.8 64.8;A35K 73.8 64.8;B762 48.5 47.6 5;B763 54.9 47.6 5;B764 61.4 51.9 5
      B772 63.7 60.9 6.2;B773 73.9 60.9 6.2;B77L 63.7 64.8 6.2;B77W 73.9 64.8 6.2;B779 76.7 71.8 6.2;B788 56.7 60.1;B789 62.8 60.1;B78X 68.3 60.1
      A3ST 56.2 44.8 7.3;A337 63.1 60.3 8.8;KC2 43.9 44.4 5.5',
    'four' => 'A342 59.4 60.3;A343 63.7 60.3;A345 67.9 63.5;A346 75.4 63.5;A388 72.7 79.8 7.1;B742 70.7 59.6 6.5;B743 70.7 59.6 6.5;B744 70.7 64.4 6.5;B748 76.3 68.4 6.5;B74S 56.3 59.6 6.5;B703 46.6 44.4 3.8
      K35R 41.5 39.9 3.8;E3CF 46.6 44.4 3.8;E3TF 46.6 44.4 3.8;C17 53 51.8 6.9;IL76 46.6 50.5 4.8;IL96 55.3 60.1;A124 69.1 73.3 7.3;B461 26.2 26.3 3.6;B462 28.6 26.3 3.6;B463 31 26.3 3.6;RJ85 28.6 26.3 3.6;RJ1H 31 26.3 3.6
      MD11 61.2 51.7 6;DC10 55.5 50.4 6;L101 54.2 47.3 6
      R135 41.5 39.9 3.8;K35E 41.5 39.9 3.8;E6 45.8 45.2 3.8;B741 70.7 59.6 6.5;BLCF 71.7 64.4 8.4;C5M 75.5 67.9 7.1;IL86 59.5 48.1 6.1;P1 38 35.4 4;B52 48.5 56.4 4
      DC86 57.1 43.4 3.8;DC87 57.1 45.2 3.8;C135 41.5 39.9 3.8;Y20 47 50 5.5;IL62 53.1 43.2 4.1',
    'rear' => 'CRJ1 26.8 21.2;CRJ2 26.8 21.2;CRJ7 32.5 23.2;CRJ9 36.2 24.9;CRJX 39.1 26.2;E135 26.3 20 2.3;E145 29.9 20 2.3;E45X 29.9 21 2.3;F70 30.9 28.1 3.3;F100 35.5 28.1 3.3;B712 37.8 28.5 3.4;DC93 36.4 28.5 3.4
      MD81 45.1 32.9 3.4;MD82 45.1 32.9 3.4;MD83 45.1 32.9 3.4;MD87 39.8 32.9 3.4;MD88 45.1 32.9 3.4;MD90 46.5 32.9 3.4;B722 46.7 32.9 3.8;T154 47.9 37.6 3.8;YK42 36.4 34.9 3.8
      AJ27 33.5 27.3 3.3;DC91 31.8 27.3 3.4;DC94 38.3 28.5 3.4;DC95 40.7 28.5 3.4;B721 40.6 32.9 3.8;T134 37.1 29 2.9;F28 27.4 23.6 3.3
      YK40 20.4 25 2.4',
    'biz' => 'GLF3 25.3 23.7;GLF4 26.9 23.7;GLF5 29.4 28.5;GLF6 30.4 30.4;GA5C 27.8 26.3;GA6C 29.3 29;GLEX 30.3 28.7;GL5T 29.5 28.7;GL7T 33.8 31.7;CL30 20.9 19.5;CL35 20.9 21;CL60 20.9 19.6;E35L 26.3 21.2;E545 19.7 20.3;E550 20.7 21.5
      F2TH 20.2 21.4;F900 20.2 21.4;FA7X 23.2 26.2;FA8X 24.5 26.3;FA6X 25.7 25.9;FA50 18.5 18.9;FA20 17.2 16.3;C510 12.4 13.2 1.6;C525 13 14.3 1.6;C25A 14.5 15.2 1.6;C25B 15.6 15.5 1.6;C25C 16.3 15.5 1.6;C550 14.4 15.9 1.6;C560 14.9 15.9 1.6
      C56X 16 17.2;C650 16.9 16.3;C680 19.4 19.3;C68A 19 22;C700 22.3 21;C750 22 19.4;H25B 15.6 15.7;E50P 12.8 12.3 1.6;E55P 15.9 16.2;LJ35 14.8 12 1.6;LJ45 17.6 14.6 1.6;LJ60 17.9 13.3;LJ75 17.6 15.5 1.6;ASTR 16.9 16.1;G150 17.3 16.9;G280 20.4 19.2;GALX 19 17.7
      PC24 16.8 17;BE40 14.8 13.3;PRM1 14 13.6;HDJT 13 12.1 1.6
      GLF2 24.4 21;GA7C 33.5 31.4;GA8C 30.4 31.4;C25M 13 14.4 1.6;C500 13.3 14.4 1.6;C501 13.3 14.4 1.6;C551 14.4 15.9 1.6;C55B 14.4 15.9 1.6;LJ24 13.2 10.9 1.6;LJ25 14.5 10.9 1.6;LJ31 14.8 13.4 1.6;LJ40 16.9 14.6 1.6;LJ55 16.8 13.3;LJ70 17.1 15.5 1.6
      FA10 13.9 13.1 1.6;HA4T 21.1 18.8;H25A 14.5 14.3;H25C 16.4 15.7;WW24 15.9 13.7 1.6;EA50 10.2 11.4 1.5;BE4W 14.8 13.3;MU30 14.8 13.3
      GA4C 26.3 26.3;SBR1 14.3 13.6;SJ30 14.3 12.9 1.6;L29B 18.4 16.6;SF50 9.4 11.8 1.6',
    'prop' => 'AT43 22.7 24.6;AT45 22.7 24.6;AT46 22.7 24.6;AT72 27.2 27.1;AT73 27.2 27.1;AT75 27.2 27.1;AT76 27.2 27.1;DH8A 22.3 25.9;DH8B 22.3 25.9;DH8C 25.7 27.4;DH8D 32.8 28.4;SF34 19.7 21.4 2.3;SB20 27.3 24.8 2.3;JS41 19.3 18.3 2
      F50 25.3 29;E120 20 19.8 2.3;D328 21.3 21 2.2;B190 17.6 17.7 1.7;BE20 13.3 16.6 1.5;B350 14.2 17.7 1.5;BE9L 10.8 15.3 1.5;SW4 18.1 17.4 1.7;C295 24.5 25.8;CN35 21.4 25.8;C27J 22.7 28.7;DHC6 15.8 19.8 1.8;L410 14.4 19.5 2;AN26 23.8 29.2
      C130 29.8 40.4 4.3;C30J 29.8 40.4 4.3;A400 45.1 42.4 5.6;P3 35.6 30.4 3.5;AN12 33.1 38 4.1;L188 31.9 30.2 3.5
      AT44 22.7 24.6;ATP 26 30.6;A748 20.4 31.2;AN24 23.5 29.2;AN32 23.8 29.2;MA60 24.7 29.2;C160 32.4 40 4.3;ATLA 31.8 36.3;CVLT 24.8 32.1;DC3 19.7 29 2.4;G159 19.4 23.9 2.3;E2 17.6 24.6 2.4;C2 17.3 24.6 2.4;CL2T 20 28.6 2.6;C212 16.2 20.3 2.5
      SH33 17.7 22.8 2.4;SH36 21.6 22.8 2.4;D228 16.6 17 1.8;E110 15.1 15.3 1.9;JS31 14.4 15.9 2;JS32 14.4 15.9 2;M28 13.1 22.1 2.1;Y12 14.9 17.2 1.8;SC7 12.2 19.8 2.2;BE30 13.4 16.6 1.5;BE10 12.2 14 1.5;BE9T 12.1 14 1.5;BE99 13.6 14 1.5
      SW3 12.9 14.1 1.7;C425 10.9 13.4 1.5;C441 11.9 15 1.5;F406 11.9 15.1 1.6;PAY1 10.6 13 1.4;PAY2 10.6 13 1.4;PAY3 13.2 14.5 1.4;DHC7 24.5 28.4;IL18 35.9 37.4 3.5
      P180 14.4 14 1.9;MU2 12 11.9 1.6;AC90 13.5 14.2 1.5;AC95 13.1 15.9 1.5;E121 12.3 14.5 1.8;P212 11.8 14 1.7;C408 16.7 22 2.2;PAY4 13.2 14.5 1.4;U21 10.8 14 1.5;AN28 13.1 22.1 2.1;NOMA 12.6 16.5 1.7;BN2T 10.9 14.9 1.4;F27 23.1 29;DHC4 22.1 29.1;DC3T 20.7 29 2.4
      AN22 57.9 64.4 6;C97 33.7 43.1 4.2;DC4 28.6 35.8 3.4;DC6 32.2 35.8 3.4;CONI 34.6 37.5 3.5;B17 22.7 31.6 2.4;US2 33.3 33.2 3.2;CVLP 24.1 32.1;C46 23.3 32.9 3;C123 23.3 33.5 3.4;S2P 13.3 22.1 2.2;E2CB 17.6 24.6 2.4;V1 12.5 14.6 1.8;U16 19.2 29.5 2.5;CAT 19.5 31.7 2.6;CL2P 19.8 28.6 2.6;B25 16.1 20.6 1.9;B26 15.4 21.3 1.8;L18 15.2 20 2',
    'light' => 'C150 7.3 10.2;C152 7.3 10.2;C172 8.3 11;C182 8.8 11;C206 8.6 11;C208 11.5 15.9 1.6;PC12 14.4 16.3 1.6;SR20 7.9 11.7;SR22 7.9 11.7;P28A 7.2 10.8;DA40 8.1 11.9;TBM7 10.6 12.7;TBM8 10.6 12.7;TBM9 10.7 12.8;BE35 8 10.2;BE36 8.4 10.2
      M20P 8.2 11;DR40 7 8.7;PA46 8.7 13.1;P46T 9 13.1;TB20 7.7 9.8;DA42 8.6 13.4;DA62 9.2 14.6;BE58 9.1 11.5;PA34 8.7 11.9;PA31 9.9 12.4 1.4;P68 9.6 12
      S22T 7.9 11.7;C170 7.6 11;C177 8.4 10.8;C180 7.9 11;C185 7.9 10.9;C210 8.6 11.2;T210 8.6 11.2;P210 8.6 11.2;T206 8.6 11;C72R 8.3 11;C82R 8.8 11;C82S 8.8 11;C82T 8.8 11;P28B 7.5 10.8;P28R 7.5 10.8;PA18 6.9 10.7;PA24 7.6 11;PA32 8.4 11;P32R 8.4 11;PA38 7 10.4;J3 6.8 10.7
      AA5 6.7 9.6;BE33 7.8 10.2;BE23 7.8 10;DV20 7.3 10.9;COL4 7.7 11;TOBA 7.7 9.9;DHC2 9.2 14.6 1.4;K100 10.4 13.7;M600 9.1 13.2;M700 9.1 13.2;EPIC 10.9 13.1;AT8T 10.9 18;TUCA 9.9 11.1;E314 11.3 11.1;KT1 10.3 10.6;TEX2 10.2 10.2;PC21 11.2 9.1;PC7 9.8 10.4;PC9 10.1 10.1
      C310 9.7 11.3;C340 10.5 11.6;C402 11.1 13.5 1.4;C414 11.1 12.5 1.4;C421 11.1 12.5 1.4;BE55 8.8 11.5;BE76 8.9 11.6;PA23 9.5 11.3;PA30 7.7 11;PA44 8.4 11.8;AEST 10.6 11.2;BN2P 10.9 14.9;P06T 8.7 11.4
      RV3 5.8 6.1 1;RV4 6.2 7 1;RV6 6.1 7;RV7 6.2 7.6;RV8 6.4 7.3 1;RV9 6.2 8.5;RV10 7.4 9.7;RV12 6.1 8.2;RV14 6.4 8.2;C120 6.6 10.2;C140 6.6 10.2;C162 6.9 9.1;C175 8.1 11;C77R 8.3 10.8;C188 8 12.7;C190 8.3 11;C195 8.3 11;C207 9.8 10.9;O1 7.9 11
      PA11 6.8 10.7;PA12 7 10.8;PA15 5.7 8.9;PA16 6.1 8.9;PA17 5.7 8.9;PA20 6.3 8.9;PA22 6.3 8.9;PA25 7.5 11;PA36 8.4 11.9;P28S 8.3 10.8;P28T 8.3 10.8;P28U 8.3 10.8;J4 6.9 11;J5 6.8 10.8;M20T 8.2 11;TB21 7.7 9.8;TB30 7.6 7.9;TAMP 7.7 9.8;RALL 7 9.7
      CH7A 6.6 10.7;CH7B 6.9 10.2;BL8 7 9.8;BL17 8 10.4;HUSK 6.9 10.8;ERCO 6.1 9.1;L8 6.1 10.7;S108 7.7 10.3;TAYB 6.7 11;AR11 6.3 11;NAVI 8.4 10.2;AA1 5.9 7.5;AC11 7.6 10;GC1 6.4 8.9;COUR 9.5 11.9;FOX 5.6 9.8;COL3 7.7 11;LNC4 7.6 9.2;EVOT 9.1 11.3
      BT36 8.4 11.5;BE17 8.2 9.8;BE19 7.9 10;BE24 7.9 10;BE77 7.3 9.1;T34P 7.9 10;T34T 8.8 10.2;T28 10.1 12.4 1.4;T6 8.8 12.8;P51 9.8 11.3;SPIT 9.1 11.2;YK52 7.7 9.3;YK50 7.7 9.5;Y18T 8.4 11.2;CJ6 8.5 10.2;F260 7.1 8.4;BDOG 7.1 9.8;CT4 7.1 7.9;CP10 7.2 8.1;E300 7 8;Z42 7.1 9.1;SB91 7.9 10.6
      DHC1 7.8 10.5;DHC3 12.8 17.7 1.7;DH3T 12.8 17.7 1.7;DH82 7.3 8.9;ST75 7.5 9.8;G164 7.1 10.9;AN2 12.7 18.2 1.9;PTS1 4.7 5.3 0.9;PTS2 5.7 6.1 0.9;SV4 6.7 8.4;BU31 6.6 7.4;PC6T 10.9 15.9 1.4;P750 11.8 12.8 1.5;GA8 8.9 12.3 1.4;PZ04 9 11.1;BROU 8.7 13.8 1.4;DO27 9.6 12;M18 9.5 17.7 1.4;AT6T 10.3 17.1 1.4
      DA50 9 13.4;G115 7.5 10;G120 8.1 10.2;HR20 6.6 8.3;R200 6.6 8.3;R300 7.5 9.8;D140 7.8 10.3;SUBA 8.2 9.4;WT9 6.4 9;EV97 6 8.1;CRUZ 6.6 8.6;SIRA 6.6 8.6;P208 6.9 8.8;NG5 6.5 8.1;VL3 6.2 8.4;FDCT 6.2 8.5
      BE18 10.4 14.5 1.5;BE50 9.6 13.8 1.4;BE56 8.8 11.5;B58T 9.1 11.5;BE60 10.3 12 1.4;BE65 10.8 14 1.5;BE70 10.8 14 1.5;BE95 7.9 11.5;C303 9.3 11.9;C404 12 14.1 1.5;C411 10.2 12.2 1.4;PA27 9.5 11.3;AC50 11.2 14.9 1.4;GA7 9.1 11.2;L200 8.6 12.3;T50 10 12.8 1.4;DOVE 12 17.4 1.6;DH89 10.5 14.6 1.3;G21 11.7 14.9 1.5;G44 9.5 12.2;G73 14.7 20.3 1.8
      C337 9.1 11.6 1.4;P337 9.1 11.6 1.4',
    'heli' => 'A109 13 11;A139 16.7 13.8;A169 14.6 12.1;A189 17.6 14.6;EC20 11.5 10;EC30 12.6 10.7;EC35 12.2 10.2;EC45 13 11;EC55 14.3 12.6;EC25 19.5 16.2;AS32 18.7 15.6;AS50 12.9 10.7;AS65 13.7 11.9;B06 11.9 10.2;B407 12.7 10.7;B412 17.1 14
      B429 13.1 11;R22 8.8 7.7;R44 11.7 10.1;R66 11.7 10.1;S76 16 13.4;S92 20.9 17.2;H60 19.8 16.4;UH1 17.4 14.6
      A119 12.9 10.8;AS55 12.9 10.7;B105 11.9 9.8;BK17 13 11;B212 17.5 14.6;B427 13 11.3;B430 15.3 12.8;B505 12.9 11.3;EC75 15.7 14.8;EH10 22.8 18.6;GAZL 12 10.5;H269 9.4 8.2;H500 9.4 8;H53S 30.2 24.1;H64 17.7 14.6;LAMA 12.9 11;LYNX 15.2 12.8;MI8 25.2 21.3
      MI24 21.4 17.3;NH90 19.6 16.3;PUMA 18.2 15;S61 22.2 18.9;TIGR 15.8 13;W3 18.8 15.7
      H160 15.7 13.4;A149 17.6 14.6;AS3B 18.7 15.6;ALO2 12.1 10.2;ALO3 12.8 11;B47G 13.2 11.3;B214 18.9 15.2;B222 15.3 12.8;B230 15.3 12.8;EXPL 11.8 10.3;UH12 12.4 10.8;UH1Y 17.8 14.9;HUCO 16.3 13.4;S58P 20.1 17.1;S58T 20.1 17.1;S61R 22.3 18.9;S64 27 22;H53 26.9 22;MI2 17.4 14.5;SURN 19 15.8;ALH 15.9 13.2;WASP 12.3 9.8;WZ10 14.2 13
      H47 30.1 18.3 3.8;H46 25.4 15.2 2.4;V22 17.5 14 3.2',
    'mil' => 'F16 15 10 1.5 fighter;F18H 17.1 12.3 2.6 fighter;F18S 18.4 13.6 2.8 fighter;F15 19.4 13 3 fighter;F22 18.9 13.6 3 fighter;F35 15.7 10.7 2.4 fighter;VF35 15.6 10.7 2.4 fighter;F5 14.4 8.1 1.5 fighter;T38 14.1 7.7 1.5 fighter
      F4 19.2 11.7 2.4 fighter;MG29 17.3 11.4 2.6 fighter;SU27 21.9 14.7 3 fighter;SU57 20.1 14.1 3 fighter;MG25 23.8 14 3 fighter;MG31 22.7 13.5 3 fighter;M346 11.5 9.7 1.8 fighter;Y130 11.5 9.8 1.8 fighter;BT7 14.3 9.3 1.6 fighter
      MIR2 14.4 9.1 1.6 delta;MIRA 15 8.2 1.5 delta;F106 21.6 11.7 2 delta;SB35 15.4 9.4 1.8 delta;LCA 13.2 8.2 1.5 delta;MG21 14.7 7.2 1.4 tailed;A4 12.2 8.4 1.5 tailed
      EUFI 16 10.9 2.2 canard;RFAL 15.3 10.9 2 canard;SB39 14.1 8.4 1.5 canard;SB37 16.4 10.6 2 canard;KFIR 15.7 8.2 1.6 canard;J10 16.9 9.8 1.7 canard;J20 21.2 13 2.8 canard
      HAWK 12 9.4 1.4 swept;AJET 12.2 9.1 1.8 swept;MRF1 15.3 8.4 1.6 swept;HAR 14.3 9.3 2 swept;JAGR 16.8 8.7 1.7 swept;TOR 16.7 13.9 2.4 swept;F14 19.1 19.5 3 swept;SU24 22.5 17.6 2.8 swept;MG23 16.7 14 1.8 swept;AMX 13.6 8.9 1.6 swept
      F86 11.4 11.3 1.5 swept;MG15 10.1 10.1 1.5 swept;MG17 11.3 9.6 1.5 swept;HUNT 14 10.3 1.5 swept;BUC 19.3 13.4 2.4 swept
      L39 12.1 9.5 1.3 straight;L159 12.7 9.5 1.3 straight;L29 10.8 10.3 1.3 straight;M339 11 10.9 1.3 straight;M345 9.8 8.5 1.2 straight;T33 11.5 11.9 1.4 straight;K8 11.6 9.6 1.3 straight;S211 9.3 8.4 1.2 straight;TS11 11.2 10.1 1.3 straight
      C101 12.5 10.6 1.3 straight;A37 8.6 10.9 1.5 straight;A10 16.3 17.5 1.5 straight;SU25 15.5 14.4 2 straight;F104 16.7 6.6 1.5 straight;U2 19.2 31.4 1.4 long;Q4 14.5 39.9 1.6 long
      GNAT 9.7 7.3 1.2 swept;SSAB 15.2 11.8 1.8 swept;FOUG 10.1 12.2 1.2 straight;JPRO 10.3 10.8 1.5 straight;STRK 10.3 11.2 1.5 straight;SB05 10.8 9.5 1.6 straight;CL41 9.8 11.1 1.5 straight;M326 10.7 10.6 1.3 straight',
  );
  # a military jet's wing and tailplane, as shares of its length: where the leading and the trailing edge are
  # at the root and at the tip, and for the second pair (a tail, or canards in front) also its share of the span
  const WINGS = array(
    'fighter' => array(0.42, 0.75, 0.62, 0.73, 0.82, 0.97, 0.92, 0.99, 0.58),
    'delta' => array(0.30, 0.88, 0.79, 0.85),
    'tailed' => array(0.36, 0.74, 0.67, 0.73, 0.81, 0.93, 0.92, 0.97, 0.5),
    'canard' => array(0.38, 0.90, 0.79, 0.86, 0.22, 0.32, 0.31, 0.34, 0.42),
    'swept' => array(0.36, 0.60, 0.56, 0.65, 0.83, 0.95, 0.92, 0.98, 0.44),
    'straight' => array(0.36, 0.57, 0.41, 0.52, 0.83, 0.95, 0.87, 0.94, 0.42),
    'long' => array(0.36, 0.49, 0.41, 0.46, 0.85, 0.95, 0.88, 0.94, 0.26),
  );
  const WIDTH = array('narrow' => 3.9, 'wide' => 5.7, 'four' => 5.6, 'rear' => 2.7, 'biz' => 2.2, 'prop' => 2.8, 'light' => 1.2, 'heli' => 2);
  const THREE = array('MD11', 'DC10', 'L101');                                # the third engine is in the tail
  const FOUR_BEHIND = array('IL62', 'L29B');                                  # two engines on each side of the tail
  const FOUR_PROPS = array('C130', 'C30J', 'A400', 'P3', 'AN12', 'L188', 'DHC7', 'IL18', 'AN22', 'C97', 'DC4', 'DC6', 'CONI', 'B17', 'US2');
  const TWO_PROPS = array('DA42', 'DA62', 'BE58', 'PA34', 'PA31', 'P68',
                           'C310', 'C340', 'C402', 'C414', 'C421', 'BE55', 'BE76', 'PA23', 'PA30', 'PA44', 'AEST', 'BN2P', 'P06T',
                           'BE18', 'BE50', 'BE56', 'B58T', 'BE60', 'BE65', 'BE70', 'BE95', 'C303', 'C404', 'C411', 'PA27', 'AC50', 'GA7', 'L200', 'T50', 'DOVE', 'DH89', 'G21', 'G44', 'G73');     # of the light ones

  private static function all() {
    static $all = null;
    if ($all === null) {
      $all = array();
      foreach (self::TYPES as $kind => $list) {
        foreach (preg_split('/[;\n]\s*/', $list) as $t) {
          $t = explode(' ', $t);
          $all[$t[0]] = array($kind, (float) $t[1], (float) $t[2], (float) ($t[3] ?? self::WIDTH[$kind]), $t[4] ?? '');
        }
      }
    }
    return $all;
  }

  public static function types($kind = null) {
    return array_map('strval', array_keys($kind === null ? self::all() : array_filter(self::all(), function ($t) use ($kind) { return $t[0] === $kind; })));
  }

  public static function kind($type) {
    return self::all()[(string) $type][0] ?? '';
  }

  # an SVG path in a square of 100 x 100; bigger aircraft are bigger, but not to scale
  public static function path($type) {
    static $made = array();
    $type = (string) $type;
    if (!isset(self::all()[$type])) { return ''; }
    if (isset($made[$type])) { return $made[$type]; }
    list($kind, $l, $span, $w, $wings) = self::all()[$type];
    $own = array('P180' => 'avanti', 'SF50' => 'vision', 'C337' => 'skymaster', 'P337' => 'skymaster', 'H47' => 'tandem', 'H46' => 'tandem', 'V22' => 'osprey')[$type] ?? null;
    $parts = $own ? self::$own($l, $span, $w) : ($kind === 'heli' ? self::helicopter($l, $span) : ($kind === 'mil' ? self::military($type, $l, $span, $w, self::WINGS[$wings]) : self::plane($type, $kind, $l, $span, $w)));
    $x = $y = array();
    foreach ($parts as $p) { foreach ($p as $c) { $x[] = $c[0]; $y[] = $c[1]; } }
    $high = max($y) - min($y);
    $size = max($high, max($x) - min($x));
    $k = 96 * pow($size / 80, 0.3) / $size;
    if ($k * $size > 98) { $k = 98 / $size; }
    $mid = (max($y) + min($y)) / 2;
    $d = '';
    foreach ($parts as $p) {
      # every outline the same way round, or two that overlap would cut a hole
      $area = 0;
      foreach ($p as $i => $c) { $n = $p[($i + 1) % count($p)]; $area += $c[0] * $n[1] - $n[0] * $c[1]; }
      if ($area < 0) { $p = array_reverse($p); }
      $d .= 'M' . implode('L', array_map(function ($c) use ($k, $mid) {
        return round(50 + $c[0] * $k, 1) . ' ' . round(50 + ($c[1] - $mid) * $k, 1);
      }, $p)) . 'Z';
    }
    return $made[$type] = $d;
  }

  # for an aircraft whose type isn't known or isn't drawn: one line around an airliner, shown dashed and never
  # filled in
  public static function outline() {
    $right = array(array(50, 6), array(54, 13), array(54, 34), array(92, 57), array(92, 64), array(54, 54), array(53, 78), array(67, 88), array(67, 93), array(50, 90));
    $left = array_map(function ($c) { return array(100 - $c[0], $c[1]); }, array_reverse(array_slice($right, 1, -1)));
    return 'M' . implode('L', array_map(function ($c) { return $c[0] . ' ' . $c[1]; }, array_merge($right, $left))) . 'Z';
  }

  private static function military($type, $l, $span, $w, $wing) {
    $h = $w * 0.55;
    $s = $span / 2;
    $out = array(array(array(0, 0), array($h * 0.35, $l * 0.07), array($h * 0.65, $l * 0.17), array($h, $l * 0.36), array($h, $l * 0.86), array($h * 0.72, $l * 0.97),
                       array(-$h * 0.72, $l * 0.97), array(-$h, $l * 0.86), array(-$h, $l * 0.36), array(-$h * 0.65, $l * 0.17), array(-$h * 0.35, $l * 0.07)));
    $pair = array();
    foreach (array_chunk($wing, 4) as $i => $c) {
      if (count($c) < 4) { break; }
      $x = $i ? $s * $wing[8] : $s;
      $pair[] = array(array(0, $l * $c[0]), array($x, $l * $c[2]), array($x, $l * $c[3]), array(0, $l * $c[1]));
    }
    # the A-10's engines stand beside the body, behind the wing
    if ($type === 'A10') { $pair[] = self::pod($h + $w * 0.5, $l * 0.58, $w * 0.45, $l * 0.2); }
    foreach ($pair as $p) {
      $out[] = $p;
      $out[] = array_map(function ($c) { return array(-$c[0], $c[1]); }, $p);
    }
    return $out;
  }

  private static function plane($type, $kind, $l, $span, $w) {
    $h = $w * 0.55;                       # a little wider than it is, to be seen when small
    $jet = in_array($kind, array('narrow', 'wide', 'four', 'rear', 'biz'), true);
    $behind = in_array($type, self::FOUR_BEHIND, true);
    $under = in_array($kind, array('narrow', 'wide', 'four'), true) && !$behind;
    $s = $span / 2;
    $out = array(self::body($h, $l));
    # wing: where the leading edge starts, chords at the root and the tip, sweep
    $root = $l * ($under ? 0.31 : ($jet ? 0.43 : ($kind === 'prop' ? 0.40 : 0.25)));
    $cr = $span * ($under ? 0.21 : ($jet ? 0.19 : ($kind === 'prop' ? 0.105 : 0.145)));
    $ct = $span * ($jet ? 0.045 : ($kind === 'prop' ? 0.06 : 0.11));
    $lean = $jet ? tan(deg2rad($kind === 'narrow' ? 27 : ($under ? 33 : 25))) : 0.04;
    $edge = function ($x) use ($root, $lean) { return $root + $x * $lean; };
    $kink = $s * 0.36;
    $wing = array(array(0, $root), array($s, $edge($s)), array($s, $edge($s) + $ct));
    if ($jet) { $wing[] = array($kink, max($root + $cr, $edge($kink) + $cr * 0.62)); }
    $wing[] = array(0, $root + $cr);
    # tailplane: at the very end on a T-tail
    $high = $behind || $kind === 'rear' || $kind === 'biz' || $kind === 'prop';
    $ts = $span * ($jet && !$high ? 0.18 : ($jet ? 0.19 : 0.16));
    $tc = $span * ($jet ? 0.105 : 0.075);
    $ty = $l - $tc * ($high ? 1.05 : 1.45);
    $tl = $jet ? 0.62 : 0.12;
    $pair = array($wing, array(array(0, $ty), array($ts, $ty + $ts * $tl), array($ts, $ty + $ts * $tl + $tc * 0.4), array(0, $ty + $tc)));
    # engines
    if ($under) {
      $two = $kind !== 'four' || in_array($type, self::THREE, true);
      foreach ($two ? array(0.33) : array(0.34, 0.66) as $at) {
        $x = $s * $at;
        $size = $two ? 1 : 0.8;
        $pair[] = self::pod($x, $edge($x) - $span * 0.075 * $size, $span * 0.034 * $size, $span * 0.13 * $size);
      }
      if (in_array($type, self::THREE, true)) { $out[] = self::pod(0, $l * 0.84, $h * 0.55, $l * 0.16); }
    } elseif ($jet) {
      $pair[] = self::pod($h + $w * 0.27, $l * 0.70, $w * 0.25, $l * 0.145);
      if ($behind) { $pair[] = self::pod($h + $w * 0.8, $l * 0.70, $w * 0.25, $l * 0.145); }
    } elseif ($kind === 'prop' || in_array($type, self::TWO_PROPS, true)) {
      foreach (in_array($type, self::FOUR_PROPS, true) ? array(0.27, 0.55) : array($kind === 'prop' ? 0.3 : 0.32) as $at) {
        $x = $s * $at;
        $y = $edge($x) - $span * 0.075;
        $pair[] = self::pod($x, $y, $span * 0.021, $span * 0.17);
        $pair[] = self::bar($x, $y, $span * 0.068, $span * 0.013);
      }
    } else {
      $out[] = self::bar(0, 0, $span * 0.085, $span * 0.018);
    }
    foreach ($pair as $p) {
      $out[] = $p;
      $out[] = array_map(function ($c) { return array(-$c[0], $c[1]); }, $p);
    }
    return $out;
  }

  # both sides of these outlines
  private static function mirrored($pair, $out) {
    foreach ($pair as $p) {
      $out[] = $p;
      $out[] = array_map(function ($c) { return array(-$c[0], $c[1]); }, $p);
    }
    return $out;
  }

  # the P.180: a small wing at the nose, the big one far back with propellers behind it
  private static function avanti($l, $span, $w) {
    $s = $span / 2;
    $x = $s * 0.3;
    return self::mirrored(array(
      array(array(0, $l * 0.13), array($s * 0.24, $l * 0.135), array($s * 0.24, $l * 0.165), array(0, $l * 0.18)),
      array(array(0, $l * 0.56), array($s, $l * 0.60), array($s, $l * 0.635), array(0, $l * 0.68)),
      array(array(0, $l * 0.90), array($s * 0.3, $l * 0.95), array($s * 0.3, $l * 0.985), array(0, $l)),
      self::pod($x, $l * 0.52, $span * 0.025, $l * 0.23), self::bar($x, $l * 0.735, $span * 0.075, $l * 0.012),
    ), array(self::body($w * 0.55, $l)));
  }

  # the SF50: straight wing, a V-tail and its one engine on the back
  private static function vision($l, $span, $w) {
    $s = $span / 2;
    return self::mirrored(array(
      array(array(0, $l * 0.42), array($s, $l * 0.47), array($s, $l * 0.53), array(0, $l * 0.60)),
      array(array(0, $l * 0.82), array($s * 0.32, $l * 0.94), array($s * 0.32, $l), array(0, $l * 0.95)),
    ), array(self::body($w * 0.55, $l), self::pod(0, $l * 0.60, $w * 0.62, $l * 0.26)));
  }

  # the Skymaster: propellers in front and behind, and two booms to the tail
  private static function skymaster($l, $span, $w) {
    $s = $span / 2;
    $x = $s * 0.27;
    $cabin = $l * 0.62;
    return self::mirrored(array(
      array(array(0, $l * 0.27), array($s, $l * 0.29), array($s, $l * 0.40), array(0, $l * 0.45)),
      array(array($x - 0.13, $l * 0.35), array($x + 0.13, $l * 0.35), array($x + 0.1, $l), array($x - 0.1, $l)),
    ), array(self::body($w * 0.5, $cabin), self::bar(0, 0, $span * 0.085, $span * 0.018), self::bar(0, $cabin - $span * 0.01, $span * 0.085, $span * 0.018),
             self::bar(0, $l * 0.89, $x, $l * 0.09)));
  }

  # blades around a point
  private static function rotor($x, $y, $r, $turn, $blades = 3) {
    $out = array();
    for ($i = 0; $i < $blades; $i++) {
      $a = deg2rad($turn + $i * 360 / $blades);
      $sin = sin($a); $cos = cos($a); $b = $r * 0.04;
      $out[] = array(array($x + $b * $cos, $y + $b * $sin), array($x + $r * $sin + $b * $cos, $y - $r * $cos + $b * $sin),
                     array($x + $r * $sin - $b * $cos, $y - $r * $cos - $b * $sin), array($x - $b * $cos, $y - $b * $sin));
    }
    return $out;
  }

  # a rotor at each end. $l is from the front blades to the back ones
  private static function tandem($l, $rotor, $w) {
    $r = $rotor / 2;
    $from = $r * 0.72; $to = $l - $r * 0.72;
    $h = $w * 0.5;
    $body = array(array(array(0, $from), array($h * 0.7, $from + $h * 0.5), array($h, $from + $h * 1.4), array($h, $to - $h), array($h * 0.6, $to),
                        array(-$h * 0.6, $to), array(-$h, $to - $h), array(-$h, $from + $h * 1.4), array(-$h * 0.7, $from + $h * 0.5)));
    return array_merge($body, self::rotor(0, $r, $r, 0), self::rotor(0, $l - $r, $r, 180));
  }

  # the V-22, its rotors turned up: they stand at the ends of the wing
  private static function osprey($l, $span, $w) {
    $s = $span / 2;
    $y = $l * 0.40;
    $out = self::mirrored(array(
      array(array(0, $l * 0.36), array($s, $l * 0.34), array($s, $l * 0.47), array(0, $l * 0.50)),
      array(array(0, $l * 0.88), array($s * 0.4, $l * 0.89), array($s * 0.4, $l), array(0, $l)),
      self::pod($s, $l * 0.32, $w * 0.24, $l * 0.24),
    ), array(self::body($w * 0.55, $l)));
    foreach (self::rotor($s, $y, 5.8, 0) as $p) {
      $out[] = $p;
      $out[] = array_map(function ($c) { return array(-$c[0], $c[1]); }, $p);
    }
    return $out;
  }

  private static function helicopter($l, $rotor) {
    $r = $rotor / 2;
    $c = $r * 0.62;                       # the rotor's centre, from the nose
    $w = $rotor * 0.095;
    $body = $boom = array();
    for ($a = 0; $a < 360; $a += 20) { $body[] = array($w * sin(deg2rad($a)), $c * 1.05 - $c * 1.05 * cos(deg2rad($a))); }
    $end = $c + $l - $r;
    $out = array($body, array(array(-$w * 0.42, $c * 1.6), array($w * 0.42, $c * 1.6), array($w * 0.2, $end), array(-$w * 0.2, $end)),
                 self::bar(0, $end - $r * 0.22, $r * 0.2, $r * 0.07), self::bar(0, $end - $r * 0.07, $r * 0.035, $r * 0.3));
    foreach (array(45, 135, 225, 315) as $a) {
      $sin = sin(deg2rad($a)); $cos = cos(deg2rad($a)); $b = $r * 0.032;
      $out[] = array(array($b * $cos, $c + $b * $sin), array($r * $sin + $b * $cos, $c - $r * $cos + $b * $sin),
                     array($r * $sin - $b * $cos, $c - $r * $cos - $b * $sin), array(-$b * $cos, $c - $b * $sin));
    }
    return $out;
  }

  private static function body($h, $l) {
    $side = array(array(0, 0), array(0.35, 0.18), array(0.62, 0.55), array(0.85, 1.2), array(1, 2.2));
    $p = array();
    foreach ($side as $c) { $p[] = array($h * $c[0], $h * $c[1]); }
    $p[] = array($h, $l * 0.70);
    $p[] = array($h * 0.62, $l * 0.86);
    $p[] = array($h * 0.16, $l);
    foreach (array_reverse($p) as $c) { if ($c[0] > 0) { $p[] = array(-$c[0], $c[1]); } }
    return $p;
  }

  # an engine: rounded in front, narrower behind
  private static function pod($x, $y, $half, $long) {
    return array(array($x - $half * 0.6, $y), array($x + $half * 0.6, $y), array($x + $half, $y + $long * 0.14), array($x + $half, $y + $long * 0.55),
                 array($x + $half * 0.55, $y + $long), array($x - $half * 0.55, $y + $long), array($x - $half, $y + $long * 0.55), array($x - $half, $y + $long * 0.14));
  }

  private static function bar($x, $y, $half, $high) {
    return array(array($x - $half, $y), array($x + $half, $y), array($x + $half, $y + $high), array($x - $half, $y + $high));
  }
}
