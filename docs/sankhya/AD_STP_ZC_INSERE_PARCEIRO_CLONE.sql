-- ============================================================================
-- Zé Cotação — Procedure de TESTE Isolada (Tabela Clone ZECOT_TGFPAR)
-- Arquivo: docs/sankhya/AD_STP_ZC_INSERE_PARCEIRO_CLONE.sql
--
-- Garantias de segurança para testar no mesmo banco Oracle da produção:
-- 1. Lê e grava EXCLUSIVAMENTE na tabela clone ZECOT_TGFPAR.
-- 2. NÃO toca na TGFPAR oficial.
-- 3. NÃO chama STP_KEYGEN_TGFNUM (não consome numeração oficial da TGFNUM).
-- 4. Faz apenas SELECT em TSICID, TSIUFS, TSIBAI e TSIEND (nunca insere em
--    tabelas auxiliares de produção; se bairro/endereço não existir, usa 0).
-- 5. Mantém a EXATA assinatura (23 IN + 3 OUT) da procedure oficial para
--    validar todo o fluxo ponta a ponta no Zé Cotação.
-- ============================================================================

CREATE OR REPLACE PROCEDURE AD_STP_ZC_INSERE_PARCEIRO_TEST (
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

    -- 1. Idempotência EXCLUSIVAMENTE na tabela clone ZECOT_TGFPAR
    BEGIN
        SELECT CODPARC
          INTO v_codparc
          FROM ZECOT_TGFPAR
         WHERE REGEXP_REPLACE(NVL(CGC_CPF, ''), '[^0-9]', '') = v_doc_limpo
           AND ROWNUM = 1;

        p_codparc_out    := v_codparc;
        p_ja_existia_out := 'S';
        RETURN;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            NULL;
    END;

    -- 2. Lookup SOMENTE LEITURA de cidade (TSICID) por IBGE, com fallback Nome + UF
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

    -- 3. Lookup SOMENTE LEITURA de bairro (TSIBAI) — nunca insere em produção; fallback 0
    IF TRIM(p_bairro) IS NOT NULL THEN
        BEGIN
            SELECT CODBAI
              INTO v_codbai
              FROM TSIBAI
             WHERE UPPER(TRIM(NOMEBAI)) = UPPER(SUBSTR(TRIM(p_bairro), 1, 50))
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                v_codbai := 0;
        END;
    END IF;

    -- 4. Lookup SOMENTE LEITURA de logradouro (TSIEND) — nunca insere em produção; fallback 0
    IF TRIM(p_logradouro) IS NOT NULL THEN
        BEGIN
            SELECT CODEND
              INTO v_codend
              FROM TSIEND
             WHERE UPPER(TRIM(NOMEEND)) = UPPER(SUBSTR(TRIM(p_logradouro), 1, 60))
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                v_codend := 0;
        END;
    END IF;

    -- 5. Numeração isolada na clone (NÃO consome TGFNUM oficial!)
    SELECT NVL(MAX(CODPARC), 0) + 1
      INTO v_codparc
      FROM ZECOT_TGFPAR;

    v_tippessoa   := CASE WHEN UPPER(TRIM(p_tippessoa)) = 'J' THEN 'J' ELSE 'F' END;
    v_razao       := SUBSTR(UPPER(TRIM(NVL(p_razaosocial, p_nomeparc))), 1, 100);
    v_nomeparc    := SUBSTR(UPPER(TRIM(NVL(NULLIF(p_nomeparc, ''), p_razaosocial))), 1, 100);
    v_ie          := SUBSTR(UPPER(TRIM(NVL(p_identinscestad, 'ISENTO'))), 1, 30);
    v_classificms := SUBSTR(UPPER(TRIM(NVL(p_classificms, 'C'))), 1, 1);
    v_bloquear    := CASE WHEN UPPER(TRIM(p_bloquear)) = 'S' THEN 'S' ELSE 'N' END;

    -- 6. Inserção EXCLUSIVAMENTE na tabela clone ZECOT_TGFPAR
    INSERT INTO ZECOT_TGFPAR (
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
END AD_STP_ZC_INSERE_PARCEIRO_TEST;
/

-- ============================================================================
-- Permissão para o mesmo usuário Oracle da aba Integração Sankhya ERP:
--
-- GRANT EXECUTE ON SANKHYA.AD_STP_ZC_INSERE_PARCEIRO_TEST TO <USUARIO_ORACLE_DO_ZECOTACAO>;
--
-- Na aba Parâmetros > Cadastro de Parceiros do ambiente de homologação:
--   - Modo de Integração: Automático via Procedure Oracle
--   - Nome da Procedure Oracle: AD_STP_ZC_INSERE_PARCEIRO_TEST
--
-- Depois de validar tudo na clone, troque o nome da procedure para
-- AD_STP_ZC_INSERE_PARCEIRO (oficial) na virada para produção.
-- ============================================================================
