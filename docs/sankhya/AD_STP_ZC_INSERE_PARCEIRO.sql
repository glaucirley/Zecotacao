-- ============================================================================
-- Zé Cotação — Procedure de Inserção Idempotente de Parceiros no Sankhya
-- Arquivo: docs/sankhya/AD_STP_ZC_INSERE_PARCEIRO.sql
--
-- Instruções para o DBA / Consultor Sankhya:
-- 1. Execute este script com o schema owner do Sankhya (ex.: SANKHYA).
-- 2. Ajuste o nome de tabelas/colunas customizadas (AD_*) se a sua base tiver
--    campos obrigatórios adicionais na TGFPAR.
-- 3. Crie o usuário dedicado de integração (ex.: ZECOTACAO_INT) e conceda
--    APENAS EXECUTE nesta procedure (bloco comentado ao final).
-- ============================================================================

CREATE OR REPLACE PROCEDURE AD_STP_ZC_INSERE_PARCEIRO (
    p_tippessoa      IN  VARCHAR2, -- 'J' ou 'F'
    p_cgc_cpf        IN  VARCHAR2, -- Somente dígitos (11 ou 14)
    p_razaosocial    IN  VARCHAR2,
    p_nomeparc       IN  VARCHAR2,
    p_identinscestad IN  VARCHAR2,
    p_email          IN  VARCHAR2,
    p_telefone       IN  VARCHAR2,
    p_cep            IN  VARCHAR2, -- Somente dígitos (8)
    p_logradouro     IN  VARCHAR2,
    p_numend         IN  VARCHAR2,
    p_complemento    IN  VARCHAR2,
    p_bairro         IN  VARCHAR2,
    p_cidade         IN  VARCHAR2,
    p_uf             IN  VARCHAR2,
    p_codibge        IN  VARCHAR2,
    p_codreg         IN  NUMBER,
    p_codtab         IN  NUMBER,
    p_codtipparc     IN  NUMBER,
    p_classificms    IN  VARCHAR2,
    p_limcred        IN  NUMBER,
    p_bloquear       IN  VARCHAR2, -- 'S' ou 'N'
    p_codvend        IN  NUMBER,
    p_produtor_rural IN  VARCHAR2, -- 'S' ou 'N'
    p_codparc_out    OUT NUMBER,
    p_ja_existia_out OUT VARCHAR2, -- 'S' ou 'N'
    p_erro_out       OUT VARCHAR2
) AS
    v_doc_limpo   VARCHAR2(20);
    v_cep_limpo   VARCHAR2(10);
    v_tel_limpo   VARCHAR2(20);
    v_codparc     NUMBER := NULL;
    v_codcid      NUMBER := NULL;
    v_codbai      NUMBER := 0;
    v_codend      NUMBER := 0;
    v_coduf       NUMBER := NULL;
    v_razao       VARCHAR2(100);
    v_nomeparc    VARCHAR2(100);
    v_ie          VARCHAR2(30);
    v_classificms VARCHAR2(1);
    v_bloquear    VARCHAR2(1);
    v_tippessoa   VARCHAR2(1);
BEGIN
    p_codparc_out    := NULL;
    p_ja_existia_out := 'N';
    p_erro_out       := NULL;

    v_doc_limpo := REGEXP_REPLACE(NVL(p_cgc_cpf, ''), '[^0-9]', '');
    v_cep_limpo := REGEXP_REPLACE(NVL(p_cep, ''), '[^0-9]', '');
    v_tel_limpo := REGEXP_REPLACE(NVL(p_telefone, ''), '[^0-9]', '');

    IF v_doc_limpo IS NULL OR LENGTH(v_doc_limpo) NOT IN (11, 14) THEN
        p_erro_out := 'CPF/CNPJ inválido (deve conter 11 ou 14 dígitos).';
        RETURN;
    END IF;

    -- 1. Idempotência: se já existir na TGFPAR pelo documento limpo, retorna o CODPARC existente
    BEGIN
        SELECT CODPARC
          INTO v_codparc
          FROM TGFPAR
         WHERE REGEXP_REPLACE(NVL(CGC_CPF, ''), '[^0-9]', '') = v_doc_limpo
           AND ROWNUM = 1;

        p_codparc_out    := v_codparc;
        p_ja_existia_out := 'S';
        RETURN;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            NULL;
    END;

    -- 2. Resolve cidade (CODCID) por código IBGE, com fallback por Nome + UF
    IF TRIM(p_codibge) IS NOT NULL THEN
        BEGIN
            SELECT CODCID
              INTO v_codcid
              FROM TSICID
             WHERE TO_CHAR(CODMUNFIS) = REGEXP_REPLACE(p_codibge, '[^0-9]', '')
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                v_codcid := NULL;
        END;
    END IF;

    IF v_codcid IS NULL AND TRIM(p_cidade) IS NOT NULL AND TRIM(p_uf) IS NOT NULL THEN
        BEGIN
            SELECT CODUFS
              INTO v_coduf
              FROM TSIUFS
             WHERE UPPER(TRIM(UF)) = UPPER(TRIM(p_uf))
               AND ROWNUM = 1;

            SELECT CODCID
              INTO v_codcid
              FROM TSICID
             WHERE UPPER(TRIM(NOMECID)) = UPPER(TRIM(p_cidade))
               AND UF = v_coduf
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                v_codcid := NULL;
        END;
    END IF;

    IF v_codcid IS NULL THEN
        p_erro_out := 'Cidade não localizada em TSICID (IBGE: ' || NVL(p_codibge, 'N/D') || ' / ' || NVL(p_cidade, 'N/D') || '-' || NVL(p_uf, 'N/D') || ').';
        RETURN;
    END IF;

    -- 3. Resolve bairro (TSIBAI) — cria se não existir, fallback 0
    IF TRIM(p_bairro) IS NOT NULL THEN
        BEGIN
            SELECT CODBAI
              INTO v_codbai
              FROM TSIBAI
             WHERE UPPER(TRIM(NOMEBAI)) = UPPER(SUBSTR(TRIM(p_bairro), 1, 50))
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                BEGIN
                    SELECT NVL(MAX(CODBAI), 0) + 1 INTO v_codbai FROM TSIBAI;
                    INSERT INTO TSIBAI (CODBAI, NOMEBAI, DTALTER)
                    VALUES (v_codbai, SUBSTR(UPPER(TRIM(p_bairro)), 1, 50), SYSDATE);
                EXCEPTION
                    WHEN OTHERS THEN
                        v_codbai := 0;
                END;
        END;
    END IF;

    -- 4. Resolve logradouro (TSIEND) — cria se não existir, fallback 0
    IF TRIM(p_logradouro) IS NOT NULL THEN
        BEGIN
            SELECT CODEND
              INTO v_codend
              FROM TSIEND
             WHERE UPPER(TRIM(NOMEEND)) = UPPER(SUBSTR(TRIM(p_logradouro), 1, 60))
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                BEGIN
                    SELECT NVL(MAX(CODEND), 0) + 1 INTO v_codend FROM TSIEND;
                    INSERT INTO TSIEND (CODEND, NOMEEND, DTALTER)
                    VALUES (v_codend, SUBSTR(UPPER(TRIM(p_logradouro)), 1, 60), SYSDATE);
                EXCEPTION
                    WHEN OTHERS THEN
                        v_codend := 0;
                END;
        END;
    END IF;

    -- 5. Gera próximo CODPARC usando rotina padrão Sankhya (fallback MAX+1)
    BEGIN
        STP_KEYGEN_TGFNUM('TGFPAR', 1, 'TGFPAR', 'CODPARC', 0, v_codparc);
    EXCEPTION
        WHEN OTHERS THEN
            SELECT NVL(MAX(CODPARC), 0) + 1 INTO v_codparc FROM TGFPAR;
    END;

    IF v_codparc IS NULL OR v_codparc <= 0 THEN
        SELECT NVL(MAX(CODPARC), 0) + 1 INTO v_codparc FROM TGFPAR;
    END IF;

    v_tippessoa   := CASE WHEN UPPER(TRIM(p_tippessoa)) = 'J' THEN 'J' ELSE 'F' END;
    v_razao       := SUBSTR(UPPER(TRIM(NVL(p_razaosocial, p_nomeparc))), 1, 100);
    v_nomeparc    := SUBSTR(UPPER(TRIM(NVL(NULLIF(p_nomeparc, ''), p_razaosocial))), 1, 100);
    v_ie          := SUBSTR(UPPER(TRIM(NVL(p_identinscestad, 'ISENTO'))), 1, 30);
    v_classificms := SUBSTR(UPPER(TRIM(NVL(p_classificms, 'C'))), 1, 1);
    v_bloquear    := CASE WHEN UPPER(TRIM(p_bloquear)) = 'S' THEN 'S' ELSE 'N' END;

    -- 6. Inserção na TGFPAR (ajuste campos AD_* obrigatórios da sua base, se houver)
    INSERT INTO TGFPAR (
        CODPARC,
        NOMEPARC,
        RAZAOSOCIAL,
        TIPPESSOA,
        CGC_CPF,
        IDENTINSCESTAD,
        EMAIL,
        TELEFONE,
        CEP,
        CODEND,
        NUMEND,
        COMPLEMENTO,
        CODBAI,
        CODCID,
        CODREG,
        CODTAB,
        CODTIPPARC,
        CLASSIFICMS,
        LIMCRED,
        BLOQUEAR,
        CODVEND,
        CLIENTE,
        FORNECEDOR,
        ATIVO,
        DTCAD,
        DTALTER
    ) VALUES (
        v_codparc,
        v_nomeparc,
        v_razao,
        v_tippessoa,
        v_doc_limpo,
        v_ie,
        SUBSTR(LOWER(TRIM(p_email)), 1, 80),
        SUBSTR(v_tel_limpo, 1, 13),
        SUBSTR(v_cep_limpo, 1, 8),
        v_codend,
        SUBSTR(TRIM(NVL(p_numend, 'S/N')), 1, 6),
        SUBSTR(TRIM(p_complemento), 1, 30),
        v_codbai,
        v_codcid,
        NVL(p_codreg, 0),
        p_codtab,
        NVL(p_codtipparc, 0),
        v_classificms,
        NVL(p_limcred, 0),
        v_bloquear,
        NVL(p_codvend, 0),
        'S',
        'N',
        'S',
        SYSDATE,
        SYSDATE
    );

    COMMIT;

    p_codparc_out    := v_codparc;
    p_ja_existia_out := 'N';
    p_erro_out       := NULL;

EXCEPTION
    WHEN OTHERS THEN
        ROLLBACK;
        p_codparc_out    := NULL;
        p_ja_existia_out := 'N';
        p_erro_out       := SUBSTR(SQLCODE || ' - ' || SQLERRM, 1, 1000);
END AD_STP_ZC_INSERE_PARCEIRO;
/

-- ============================================================================
-- Bloco de permissões mínimas para o usuário Oracle dedicado (executar como DBA):
--
-- CREATE USER ZECOTACAO_INT IDENTIFIED BY "TROQUE_ESTA_SENHA_FORTE";
-- GRANT CREATE SESSION TO ZECOTACAO_INT;
-- GRANT EXECUTE ON SANKHYA.AD_STP_ZC_INSERE_PARCEIRO TO ZECOTACAO_INT;
--
-- Observação: o teste de conexão do painel também consulta ALL_OBJECTS para
-- confirmar se a procedure existe e está VALID (visão pública padrão do Oracle).
-- ============================================================================
