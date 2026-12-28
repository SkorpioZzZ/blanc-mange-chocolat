-- 0008 : moteur de partie (SKO-31).
-- Règle « moins de 3 joueurs pendant 120 s → partie abandonnée » (docs/machine-etats.md).
-- Pour compter les 120 s, il faut retenir l'heure à laquelle la room est passée sous
-- 3 joueurs connectés. NULL = effectif suffisant. Remis à NULL dès que 3 joueurs sont là.
ALTER TABLE room ADD COLUMN sous_effectif_depuis TIMESTAMPTZ;
