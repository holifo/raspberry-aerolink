-- Aircraft that tar1090-db lacks or has without a type, heard by a station and looked up one by one. What
-- tar1090-db says goes first. Applied like the schema, and after each download (scripts/aerolink/aircraft.py).
INSERT INTO aircraft (hex, reg, type, model) VALUES
('896702', 'A6-JHF', 'A359', 'AIRBUS A-350-900'),
('896703', 'A6-JHG', 'A359', 'AIRBUS A-350-900'),
('89678A', 'A6-EJG', 'A20N', 'AIRBUS A-320neo'),
('4BB1A7', 'TC-LMG', 'B789', 'BOEING 787-9 Dreamliner'),
('717011', 'HZ-ASBG', 'A21N', 'AIRBUS A-321neo'),
('424CA1', 'M-ALIN', 'GLEX', 'BOMBARDIER BD-700 Global 6000/6500'),
('50059E', 'T7-LTEAM', 'GA8C', 'GULFSTREAM G-8 G800'),
-- airhistory.net
('A4155F', 'N362SW', 'B733', 'BOEING 737-300'),
('5000A5', 'S5-BBV', 'C56X', 'CESSNA 560XL Citation XLS+')
ON CONFLICT (hex) DO UPDATE SET type = excluded.type, model = excluded.model, reg = COALESCE(aircraft.reg, excluded.reg)
  WHERE COALESCE(aircraft.type, '') = '';
