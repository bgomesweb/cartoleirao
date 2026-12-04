-- Temporada encerrada: quando preenchido, o site passa a mostrar o resumo
-- de fim de temporada (fim-de-jogo.php) ao clicar num time da classificação.
ALTER TABLE seasons ADD COLUMN finished_at DATETIME NULL AFTER registration_deadline;
