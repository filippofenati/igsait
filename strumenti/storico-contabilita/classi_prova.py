import re
# (nome, regex forti); l'ordine conta solo per la stampa: si assegna se una sola categoria corrisponde
TIPI=[
 ('Ripristino barriere', r'BARRIER|SICURVIA|GUARD.?RAIL|ATTENUATOR|CUSPIDE|INCIDENT|SINISTR|\bINC[\.\s]|\bTS\s?\d|BROH|ONDA TRIPLA|TRIPLA ONDA'),
 ('Sostituzione new jersey', r'JERSEY|\bNJ\b'),
 ('Sfalcio banchina', r'SFALC\w*\s+(\w+\s+){0,3}BANCH|BANCHIN\w*\s+(\w+\s+){0,2}SFALC'),
 ('Sfalcio totale', r'SFALC'),
 ('Tosature aree di servizio', r'TOSATUR'),
 ('Potature e abbattimento piante', r'POTATUR|ABBATTIM|PIANTE|ARBORE|ALBER'),
 ('Diserbo', r'DISERB'),
 ('Pulizia rete', r'PULIZIA\s+(\w+\s+){0,2}RETE|PUL\.?\s*RETE|RETE\s+DI\s+RECINZ\w*\s+PULIZ'),
 ('Pulizia meccanizzata', r'MECCANIZZ|SPAZZATRIC'),
 ('Pulizia piazzole e aree di servizio', r'VUOTATUR|PIAZZOL|SPAZZAMENT|CESTIN|\bCBS\b|AREA GIOCHI'),
 ('Pulizia margini e spartitraffico', r'PUL\w*\.?\s+(\w+\s+){0,2}MARGIN|MARGINE|SPARTITRAFFICO'),
 ('Spurgo pozzetti, canalette e fossi', r'SPURG|POZZETT|CANALETT|FOSS[OI]|TOMBIN|CUNETT|CADITOI'),
 ('Ripristino recinzione', r'RECINZION'),
 ('Segnaletica', r'SEGNALETIC|CARTELL|DELINEATOR|SEGN\.|BANDE RUMOROSE'),
 ('Ripristino pavimentazione', r'BUCH|PAVIMENTAZ|CONGLOMERAT|ASFALT'),
 ('Opere civili e fabbricati', r'FABBRICAT|OPERE CIVILI|CORDOL|MURO|MURET'),
 ('Disgaggio', r'DISGAGG'),
 ('Bonifica e rimozione rifiuti', r'BONIFIC|RIFIUT|ETERNIT|AMIANTO|SMALTIMENT'),
 ('Noleggio cassoni', r'CASSON'),
 ('Assistenza e guardiania', r'ASSISTENZ|GUARDIANI|SORVEGLIANZ'),
 ('Lavaggio', r'LAVAGG'),
 ('Servizio invernale', r'\bNEVE\b|SPARGIMENT|ANTIGELO|SALATUR'),
 ('Frane e scarpate', r'FRANA|FRANE|SCARPAT\w*\s+(\w+\s+){0,2}RIPRIST'),
]
COMP=[(n,re.compile(p)) for n,p in TIPI]
def classifica(testo):
    t=(testo or '').upper()
    hit=[n for n,p in COMP if p.search(t)]
    if 'Sfalcio banchina' in hit and 'Sfalcio totale' in hit: hit.remove('Sfalcio totale')
    # «ripristino barriere» vince su segnaletica/recinzione quando il testo è un incidente con barriere
    return hit
