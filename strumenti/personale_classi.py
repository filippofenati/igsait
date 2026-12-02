import re, unicodedata
def norm(s):
    s=unicodedata.normalize('NFD',s); s=''.join(c for c in s if not unicodedata.combining(c)); return s.lower()
# (codice, nome nuovo tipo se da creare, gruppo, sensibile, rinnovo) per i nuovi tipi
NUOVI={
 'doc_identita':("Documento d'identità e tessera sanitaria",'Documenti personali',0,'nuovo'),
 'iban':('Coordinate bancarie (IBAN)','Documenti personali',0,'nuovo'),
 'consegna_dpi':('Consegna DPI','Sicurezza',0,'nuovo'),
 'verbale_formazione':('Verbale di formazione, informazione e addestramento','Formazione',0,'nuovo'),
 'nomina':('Nomine per la sicurezza (antincendio, primo soccorso, preposto)','Sicurezza',0,'nuovo'),
 'regolamenti':('Ricevute di regolamenti, disciplinari, manuali e policy (ASPI, HSE, aziendali)','Sicurezza',0,'nuovo'),
 'contratto_archivio':('Documenti del contratto (lettere, UNILAV, proroghe: archivio)','Contratto',0,'nuovo'),
 'cedolini':('Buste paga','Rapporto di lavoro',1,'nuovo'),
 'attestati':('Attestati di formazione (da classificare)','Formazione',0,'nuovo'),
 'trasparenza':('Informativa (decreto trasparenza, CCNL)','Contratto',0,'nuovo'),
 'privacy':('Consenso al trattamento dei dati','Documenti personali',0,'nuovo'),
 'passaggio':('Lettera di passaggio / acquisizione (cambio appalto)','Contratto',0,'nuovo'),
 'disciplinare':('Contestazioni e provvedimenti disciplinari','Rapporto di lavoro',1,'nuovo'),
 'infortunio':('Infortuni','Sorveglianza sanitaria',1,'nuovo'),
 'pignoramento':('Pignoramenti e cessioni del quinto','Rapporto di lavoro',1,'nuovo'),
 'fiscale':('Detrazioni, ANF, TFR e documenti fiscali','Rapporto di lavoro',1,'nuovo'),
 'sindacato':('Sindacato e conciliazioni','Rapporto di lavoro',1,'nuovo'),
 'trasferte':('Trasferte','Rapporto di lavoro',0,'nuovo'),
 'acconti':('Acconti e anticipi','Rapporto di lavoro',1,'nuovo'),
 'autorizzazione_mezzi':('Autorizzazione all\'uso dei mezzi aziendali','Guida',0,'nuovo'),
 'tirocinio':('Tirocinio','Contratto',0,'nuovo'),
 'tesserino':('Tesserino di riconoscimento e badge','Documenti personali',0,'nuovo'),
 'dichiarazioni':('Dichiarazioni del dipendente','Documenti personali',0,'nuovo'),
 'comunicazioni':('Comunicazioni e corrispondenza','Rapporto di lavoro',0,'nuovo'),
 'altro':('Altri documenti del personale','Documenti personali',1,'nuovo'),
}
R=[  # (regex sul percorso normalizzato (cartelle + nome file), tipo)
 (r'infortun|inail|cartella clinica|pronto soccorso|certificato medico', 'infortunio'),
 (r'pignorament|cessione del quinto|quinto|ex art 547|cpc|terzicpi|tribunale', 'pignoramento'),
 (r'contestazion|provvediment|disciplinare(?! aspi)|richiamo|sanzion', 'disciplinare'),
 (r'disciplinare aspi|ricevuta disciplinare|regolamento|indirizzi operativi|manuale aspi|policy|codice etico', 'regolamenti'),
 (r'(^|/)\d{4} \d{2} [a-z\' ]+\.pdf$|cedolin|busta paga|buste paga|lul\b', 'cedolini'),
 (r'ugl|sindacat|conciliazion|vertenz|avvocat|legale', 'sindacato'),
 (r'idoneit|giudizio|visita medica|sorveglianza sanitaria|medico competente|esami|esito visita|certificato idoneita', 'visita_medica'),
 (r'nomina', 'nomina'),
 (r'permesso (di )?soggiorno|\bpds\b|\bp ?s\b.*(rinnovo|scad)|ric(evuta)? (di )?rinnovo|ticket rinnovo|scad\.? ps|kit postale|questura|appuntament|prenotazione', 'permesso_soggiorno'),
 (r'mancato possesso patente', 'dichiarazioni'),
 (r'patente|\bpat\b|scad pat|cqc|carta di qualificazione', 'patente'),
 (r'proposta', 'proposta'),
 (r'\bcv\b|curriculum|candidat', 'cv'),
 (r'trasfert|costi chilometrici|rimb\w* km|ospitalit', 'trasferte'),
 (r'rinuncia|liberatori|\blib\b', 'dichiarazioni'),
 (r'prorog|prororga|trasf t|trasf\b|_pro\b|\bpro\d?\b|trasformazion|_tra\b|dimission|_dim\b|\bdim\b|_lic\b|\blic\b|licenziam|cessazion|passaggio di livello|_ces\b', 'variazione'),
 (r'unilav|lettera (di )?assunzione|assunzione|_ass\b|\bass\b|contratt|lettera.*otd|\botd\b|\boti\b|^\d{15,17}( \w+)?\.(pdf|xml)$', 'assunzione'),
 (r'passaggio|acquisizione|cambio appalto', 'passaggio'),
 (r'trasparenza|trasp\b|informativa ccnl|ricevuta informativa', 'trasparenza'),
 (r'consenso|tratt\w* (dei )?dati|privacy|gdpr', 'privacy'),
 (r'\bdpi\b|ricevuta dpi|consegna.*indument|vestiario|dispositivi (di )?protezione', 'consegna_dpi'),
 (r'verbale.*formazione|informazione e addestramento', 'verbale_formazione'),
 (r'primo soccorso|\bbls\b|pronto intervento', 'primo_soccorso'),
 (r'antincendio', 'antincendio'),
 (r'preposto|capo ?squadra', 'preposto'),
 (r'\bple\b|piattaform', 'ple'),
 (r'\bgru\b', 'gru_autocarro'),
 (r'carrell|muletto', 'carrelli'),
 (r'movimento terra|\bmmt\b|escavator|terna', 'mmt'),
 (r'trattor', 'trattori'),
 (r'decespugli|motosega', 'decespugliatori'),
 (r'ponteggi', 'ponteggi'),
 (r'lavori in quota|dpi (di )?iii|anticaduta', 'quota_dpi3'),
 (r'spazi confinati', 'spazi_confinati'),
 (r'segnaletica.*preposto|preposto.*segnaletica', 'segnaletica_di_preposto'),
 (r'segnaletic|d ?i 22|22 01 2019|cantieri stradali', 'segnaletica_di'),
 (r'induction', 'induction'),
 (r'riformiamoci|ri formiamoci', 'aspi_riformiamoci'),
 (r'formazione generale|formazione specifica|rischio (basso|medio|alto)|attestato.*sicurezza|corso sicurezza|\bsicurezza\b', 'generale_specifica'),
 (r'\brls\b', 'rls'),
 (r'saldat', 'saldatura'), (r'fitosanitar|patentino', 'fitosanitari'), (r'amianto', 'amianto'), (r'diisocianat', 'diisocianati'), (r'spazzaneve|spargisale', 'spazzaneve'),
 (r'manovre', 'permesso_manovre'),
 (r'ordine di servizio|\bods\b', 'ordine_servizio'),
 (r'iban|coordinate bancarie|conto corrente', 'iban'),
 (r'tesserino|badge|tessera (di )?riconoscimento|buoni pasto|tessere', 'tesserino'),
 (r"document[oi]? d ?identit|carta d ?identit|\bc ?i\b|\bci\b|\bc ?f\b|carta (d )?identit|passaporto|tessera sanitaria|codice fiscale|residenza|\bd ?i\b|documenti", 'doc_identita'),
 (r'detrazion|\banf\b|assegni|tfr|fondo|previdenz|cud|certificazione unica|730', 'fiscale'),
 (r'accont|anticip|prestito', 'acconti'),
  (r'autorizzazione.*(automezz|mezz|veicol)', 'autorizzazione_mezzi'),
 (r'tirocinio|stage', 'tirocinio'),
 (r'dichiarazion|autocertificaz', 'dichiarazioni'),
 (r'attestat', 'attestati'),
 (r'comunicazion|lettera|\.msg$|pec|risposta|convocazion|\brol\b|ferie|permess|assenz|congedo|variazione sede|richiesta', 'comunicazioni'),
]
SCARTA=re.compile(r'(thumbs\.db|\.css|\.htm|\.html|\.gif|\.svg|\.download|\.js|desktop\.ini|~\$)', re.I)
def classifica(rel):
    """rel: percorso relativo alla cartella del dipendente (cartelle/nome file)."""
    n=re.sub(r"[._\-'’`]",' ',norm(rel)); n=re.sub(r' (pdf|docx?|jpe?g|png|rtf|msg|xlsx?|jfif|p7m|xml|zip|txt|odt|tiff?|bmp|heic)$',r'.\1',n)
    n=re.sub(r'\s+',' ',n)
    for rx,t in R:
        if re.search(rx,n): return t
    cart='/'.join(n.split('/')[:-1])
    if re.search(r'attestat|formazion|corsi', cart): return 'attestati'
    if re.search(r'(^|/)(20\d\d|assunzione|oti|otd)', cart): return 'contratto_archivio'
    return 'altro'
