import re,unicodedata
def norm(s):
    s=unicodedata.normalize('NFD',s); s=''.join(c for c in s if not unicodedata.combining(c)).lower()
    return re.sub(r'\s+',' ',re.sub(r"[._\-'’`]",' ',s))
# codice: (nome, gruppo, versioni, campo scadenza del mezzo)
TIPI={
 'libretto':('Libretto / carta di circolazione e allegato tecnico','Circolazione','aggiorna',''),
 'bollo':('Bollo','Circolazione','aggiorna','scad_bollo'),
 'revisione':('Revisione','Circolazione','aggiorna','scad_revisione'),
 'tachigrafo':('Verifica del tachigrafo','Circolazione','aggiorna','scad_tachigrafo'),
 'assicurazione':('Assicurazione (polizza, contrassegno, carta verde)','Circolazione','aggiorna','scad_assicurazione'),
 'conto_proprio':('Licenza conto proprio / iscrizione albo','Circolazione','aggiorna',''),
 'leasing':('Leasing, noleggio e finanziamento','Proprietà','nuovo','scad_leasing'),
 'proprieta':('Acquisto, proprietà, immatricolazione e volture','Proprietà','nuovo',''),
 'verifica_gru':('Verifiche periodiche di gru e apparecchi di sollevamento','Sicurezza','aggiorna',''),
 'registro_controllo':('Registro di controllo','Sicurezza','aggiorna',''),
 'ce':('Dichiarazione CE di conformità','Sicurezza','nuovo',''),
 'manuale':('Manuali d\'uso e manutenzione, cataloghi','Tecnici','nuovo',''),
 'garanzia':('Garanzia','Tecnici','nuovo',''),
 'manutenzione':('Manutenzioni e riparazioni (fatture, preventivi)','Manutenzione','nuovo',''),
 'sinistro':('Sinistri','Eventi','nuovo',''),
 'multa':('Multe e verbali','Eventi','nuovo',''),
 'carte':('Telepass, Viacard e carte carburante','Circolazione','nuovo',''),
 'foto':('Foto del mezzo','Tecnici','nuovo',''),
 'autorizzazioni':('Autorizzazioni (manovre, trasporti eccezionali, ASL)','Circolazione','nuovo',''),
 'comunicazioni':('Comunicazioni e corrispondenza','Altro','nuovo',''),
 'altro':('Altri documenti del mezzo','Altro','nuovo',''),
}
R=[
 (r'sinistr|incident|denuncia|\bcid\b|perizi|constatazione', 'sinistro'),
 (r'multa|verbal[ei] (di )?(accertament|contestaz)|contravvenz|sanzion', 'multa'),
 (r'tachigraf', 'tachigrafo'),
 (r'revision|app ?to rev|collaudo', 'revisione'),
 (r'bollo|tassa (di )?possesso', 'bollo'),
 (r'registro (di )?controllo', 'registro_controllo'),
 (r'vrf gru|verific\w* (periodic\w* )?(gru|sollevament|ple|funi|catene)|inail|\bgru\b.*verific|verbale di verifica|\bvrf\b', 'verifica_gru'),
 (r'assicuraz|polizz|\brca\b|carta verde|contrassegno|quietanz|unipol|generali|allianz|reale mutua|cattolica|axa', 'assicurazione'),
 (r'leasing|locazione|noleggio|\bnolo\b|finanziament|riscatt|vincolo|alba |\bbnp\b|\bctr \d', 'leasing'),
 (r'conto proprio|licenza|albo', 'conto_proprio'),
 (r'autorizzazion|\basl\b|trasporto eccezionale|transito', 'autorizzazioni'),
 (r'contratt|contabile|ordine', 'leasing' if False else 'proprieta'),
 (r'libretto|carta (di )?circolazione|permesso (di )?circolazione|all ?tecnico|allegato tecnico|\bdgm\b', 'libretto'),
 (r'telepass|viacard|carta carburante|\bdkv\b|\bq8\b|fuel', 'carte'),
 (r'certificato di proprieta|\bcdp\b|atto di vendita|passaggio di proprieta|voltura|immatricolaz|targ[ah] prova|\bddt\b|fattura (di )?acquisto|acquisto|vendita|demolizion|radiazion|\bpra\b|\bpi\d{6,}|bo\d{4,} (pr|an)', 'proprieta'),
 (r'\bce\b|conformit', 'ce'),
 (r'caratteristiche|descrizione|omologazion|radio code', 'manuale'),
 (r'manual|uso e manutenzione|catalog|ricambi|istruzion|libretto uso|scheda tecnica|depliant|brochure', 'manuale'),
 (r'garanzi', 'garanzia'),
 (r'manutenz|officina|tagliand|riparaz|preventiv|\bft ?nr\b|fattura|carrozzeri|gommist|pneumatic|ricambio|intervento|allestiment', 'manutenzione'),
 (r'\.msg$|mail|comunicaz|lettera|pec', 'comunicazioni'),
]
SCARTA=re.compile(r'(thumbs\.db|\.lnk$|desktop\.ini|~\$)', re.I)
def classifica(rel):
    n=norm(rel); n=re.sub(r' (pdf|docx?|jpe?g|png|msg|xlsx?|jfif|p7m|zip|heic|mp4|mov)$',r'.\1',n)
    for rx,t in R:
        if re.search(rx,n): return t
    if re.search(r'(^|/)([a-z]{2} ?\d{3} ?[a-z]{2}|[a-z]{3} ?\d{3})\.pdf$',n): return 'libretto'
    if re.search(r'\.(jpe?g|png|jfif|heic|gif|bmp)$',n) or re.search(r'(^|/)foto',n): return 'foto'
    return 'altro'
