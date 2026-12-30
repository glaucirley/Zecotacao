-- ============================================================================
-- Zé Cotação — Procedure OFICIAL de Inserção Idempotente na JIVA.TGFPAR
-- Arquivo: docs/sankhya/AD_STP_ZC_INSERE_PARCEIRO.sql
--
-- Instruções para o DBA / Consultor Sankhya:
-- 1. Execute este script com o schema owner do Sankhya/Jiva (JIVA).
-- 2. Baseado no DDL real de JIVA.ZECOT_TGFPAR / JIVA.TGFPAR com TODOS os
--    67 campos NOT NULL preenchidos com defaults padrão Sankhya/Jiva.
-- 3. Conceda EXECUTE ao mesmo usuário Oracle configurado na aba
--    Parâmetros > Integração Sankhya ERP (bloco comentado ao final).
-- ============================================================================

CREATE OR REPLACE PROCEDURE JIVA.AD_STP_ZC_INSERE_PARCEIRO (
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
    v_doc_limpo    VARCHAR2(20);
    v_cep_limpo    VARCHAR2(10);
    v_tel_limpo    VARCHAR2(20);
    v_codparc      NUMBER := NULL;
    v_codcid       NUMBER := NULL;
    v_codbai       NUMBER := 0;
    v_codend       NUMBER := 0;
    v_coduf        NUMBER := NULL;
    v_razao        VARCHAR2(120);
    v_nomeparc     VARCHAR2(120);
    v_ie           VARCHAR2(16);
    v_classificms  VARCHAR2(1);
    v_bloquear     VARCHAR2(1);
    v_tippessoa    VARCHAR2(1);
    v_cpf_rural    VARCHAR2(11);
    v_email_limpo  VARCHAR2(255);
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

    -- 1. Idempotência: se já existir na JIVA.TGFPAR pelo documento limpo, retorna CODPARC existente
    BEGIN
        SELECT CODPARC
          INTO v_codparc
          FROM JIVA.TGFPAR
         WHERE REGEXP_REPLACE(NVL(CGC_CPF, ''), '[^0-9]', '') = v_doc_limpo
           AND ROWNUM = 1;

        p_codparc_out    := v_codparc;
        p_ja_existia_out := 'S';
        RETURN;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            NULL;
    END;

    -- 2. Resolve cidade (CODCID) em JIVA.TSICID por IBGE, com fallback Nome + UF
    IF TRIM(p_codibge) IS NOT NULL THEN
        BEGIN
            SELECT CODCID
              INTO v_codcid
              FROM JIVA.TSICID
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
              FROM JIVA.TSIUFS
             WHERE UPPER(TRIM(UF)) = UPPER(TRIM(p_uf))
               AND ROWNUM = 1;

            SELECT CODCID
              INTO v_codcid
              FROM JIVA.TSICID
             WHERE UPPER(TRIM(NOMECID)) = UPPER(TRIM(p_cidade))
               AND UF = v_coduf
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                v_codcid := NULL;
        END;
    END IF;

    IF v_codcid IS NULL THEN
        p_erro_out := 'Cidade não localizada em JIVA.TSICID (IBGE: ' || NVL(p_codibge, 'N/D') || ' / ' || NVL(p_cidade, 'N/D') || '-' || NVL(p_uf, 'N/D') || ').';
        RETURN;
    END IF;

    -- 3. Resolve bairro (JIVA.TSIBAI) — cria se não existir, fallback 0
    IF TRIM(p_bairro) IS NOT NULL THEN
        BEGIN
            SELECT CODBAI
              INTO v_codbai
              FROM JIVA.TSIBAI
             WHERE UPPER(TRIM(NOMEBAI)) = UPPER(SUBSTRB(TRIM(p_bairro), 1, 50))
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                BEGIN
                    SELECT NVL(MAX(CODBAI), 0) + 1 INTO v_codbai FROM JIVA.TSIBAI;
                    INSERT INTO JIVA.TSIBAI (CODBAI, NOMEBAI, DTALTER)
                    VALUES (v_codbai, SUBSTRB(UPPER(TRIM(p_bairro)), 1, 50), SYSDATE);
                EXCEPTION
                    WHEN OTHERS THEN
                        v_codbai := 0;
                END;
        END;
    END IF;

    -- 4. Resolve logradouro (JIVA.TSIEND) — cria se não existir, fallback 0
    IF TRIM(p_logradouro) IS NOT NULL THEN
        BEGIN
            SELECT CODEND
              INTO v_codend
              FROM JIVA.TSIEND
             WHERE UPPER(TRIM(NOMEEND)) = UPPER(SUBSTRB(TRIM(p_logradouro), 1, 60))
               AND ROWNUM = 1;
        EXCEPTION
            WHEN NO_DATA_FOUND THEN
                BEGIN
                    SELECT NVL(MAX(CODEND), 0) + 1 INTO v_codend FROM JIVA.TSIEND;
                    INSERT INTO JIVA.TSIEND (CODEND, NOMEEND, DTALTER)
                    VALUES (v_codend, SUBSTRB(UPPER(TRIM(p_logradouro)), 1, 60), SYSDATE);
                EXCEPTION
                    WHEN OTHERS THEN
                        v_codend := 0;
                END;
        END;
    END IF;

    -- 5. Gera próximo CODPARC pela rotina oficial Sankhya (fallback MAX+1)
    BEGIN
        JIVA.STP_KEYGEN_TGFNUM('TGFPAR', 1, 'TGFPAR', 'CODPARC', 0, v_codparc);
    EXCEPTION
        WHEN OTHERS THEN
            SELECT NVL(MAX(CODPARC), 0) + 1 INTO v_codparc FROM JIVA.TGFPAR;
    END;

    IF v_codparc IS NULL OR v_codparc <= 0 THEN
        SELECT NVL(MAX(CODPARC), 0) + 1 INTO v_codparc FROM JIVA.TGFPAR;
    END IF;

    v_tippessoa   := CASE WHEN UPPER(TRIM(p_tippessoa)) = 'J' THEN 'J' ELSE 'F' END;
    v_razao       := SUBSTRB(UPPER(TRIM(NVL(p_razaosocial, p_nomeparc))), 1, 120);
    v_nomeparc    := SUBSTRB(UPPER(TRIM(NVL(NULLIF(p_nomeparc, ''), p_razaosocial))), 1, 120);
    v_ie          := SUBSTRB(UPPER(TRIM(NVL(NULLIF(p_identinscestad, ''), 'ISENTO'))), 1, 16);
    v_classificms := SUBSTRB(UPPER(TRIM(NVL(NULLIF(p_classificms, ''), 'C'))), 1, 1);
    v_bloquear    := CASE WHEN UPPER(TRIM(p_bloquear)) = 'S' THEN 'S' ELSE 'N' END;
    v_email_limpo := LOWER(TRIM(p_email));
    v_cpf_rural   := CASE WHEN UPPER(TRIM(p_produtor_rural)) = 'S' AND LENGTH(v_doc_limpo) = 11 THEN v_doc_limpo ELSE NULL END;

    -- 6. Inserção na JIVA.TGFPAR com TODOS os 67 campos NOT NULL preenchidos
    INSERT INTO JIVA.TGFPAR (
        CODPARC,
        CODVEND,
        NOMEPARC,
        RAZAOSOCIAL,
        TIPPESSOA,
        CODEND,
        NUMEND,
        COMPLEMENTO,
        CODBAI,
        CODCID,
        CODREG,
        CEP,
        TELEFONE,
        EMAIL,
        EMAILNFE,
        DTCAD,
        DTALTER,
        IDENTINSCESTAD,
        CGC_CPF,
        CPFPRODRURAL,
        CODTAB,
        CLIENTE,
        FORNECEDOR,
        TRANSPORTADORA,
        VENDEDOR,
        AGENCIA,
        CODTIPPARC,
        CODBCO,
        CLASSIFICMS,
        TARE,
        IPIINCICMS,
        RETEMISS,
        RETEMINSS,
        ATIVO,
        LIMCRED,
        BLOQUEAR,
        EVENDA,
        ECOMPRA,
        CTAADIANT,
        CODASSESSOR,
        CALCINSS,
        CODUSU,
        RETEMPIS,
        RETEMCOFINS,
        RETEMCSL,
        TEMIPI,
        DESCBONIF,
        IMPLAUDOLOTE,
        MEDICO,
        TIPOFATUR,
        MOTORISTA,
        DESCSTIVA,
        OPERLOGIST,
        AGRONOMO,
        PRODUTORTEMNF,
        TIPANEXONFE,
        FLEX,
        SIMPLES,
        CODUSUCOBR,
        EMAILDANFE,
        PERMITECORTE,
        STATUSEDZ,
        SITRECEITA,
        SITSINTEGRA,
        SITCCF,
        USATABCRFORN,
        ARTPRECAD,
        GERCTRCAUTO,
        CODLOCALPADRAO,
        ENTREGAENDCONTATO,
        RETSTVENDA,
        TIPOGERBOLETO,
        TIPOGERBOLETODUP,
        BOLDESTEMAIL,
        APLICLEITRANSP,
        ENVIPEDEMAILTOP,
        INTEGRAECONECT,
        BASEPRAZOECONECT,
        BASEPARCELECONECT,
        PERFILECONECT,
        AD_ORIGCAD,
        AD_VENDCAD
    ) VALUES (
        v_codparc,
        NVL(p_codvend, 0),
        v_nomeparc,
        v_razao,
        v_tippessoa,
        v_codend,
        SUBSTRB(TRIM(NVL(NULLIF(p_numend, ''), 'S/N')), 1, 6),
        SUBSTRB(TRIM(p_complemento), 1, 30),
        v_codbai,
        v_codcid,
        NVL(p_codreg, 0),
        SUBSTRB(v_cep_limpo, 1, 8),
        SUBSTRB(v_tel_limpo, 1, 13),
        SUBSTRB(v_email_limpo, 1, 80),
        SUBSTRB(v_email_limpo, 1, 255),
        SYSDATE,
        SYSDATE,
        v_ie,
        SUBSTRB(v_doc_limpo, 1, 14),
        v_cpf_rural,
        p_codtab,
        'S', -- CLIENTE
        'N', -- FORNECEDOR
        'N', -- TRANSPORTADORA
        'N', -- VENDEDOR
        'N', -- AGENCIA
        NVL(p_codtipparc, 0),
        0,   -- CODBCO
        v_classificms,
        'N', -- TARE
        'N', -- IPIINCICMS
        'N', -- RETEMISS
        'N', -- RETEMINSS
        'S', -- ATIVO
        NVL(p_limcred, 0),
        v_bloquear,
        'N', -- EVENDA
        'N', -- ECOMPRA
        'N', -- CTAADIANT
        0,   -- CODASSESSOR
        'N', -- CALCINSS
        0,   -- CODUSU
        'N', -- RETEMPIS
        'N', -- RETEMCOFINS
        'N', -- RETEMCSL
        'S', -- TEMIPI
        'L', -- DESCBONIF
        'N', -- IMPLAUDOLOTE
        'N', -- MEDICO
        'L', -- TIPOFATUR
        'N', -- MOTORISTA
        'S', -- DESCSTIVA
        'N', -- OPERLOGIST
        'N', -- AGRONOMO
        'S', -- PRODUTORTEMNF
        'X', -- TIPANEXONFE
        'S', -- FLEX
        'N', -- SIMPLES
        0,   -- CODUSUCOBR
        'N', -- EMAILDANFE
        'S', -- PERMITECORTE
        'P', -- STATUSEDZ
        'I', -- SITRECEITA
        'I', -- SITSINTEGRA
        'I', -- SITCCF
        'N', -- USATABCRFORN
        'N', -- ARTPRECAD
        'N', -- GERCTRCAUTO
        0,   -- CODLOCALPADRAO
        'N', -- ENTREGAENDCONTATO
        'N', -- RETSTVENDA
        'I', -- TIPOGERBOLETO
        'I', -- TIPOGERBOLETODUP
        'A', -- BOLDESTEMAIL
        'S', -- APLICLEITRANSP
        'A', -- ENVIPEDEMAILTOP
        'N', -- INTEGRAECONECT
        1,   -- BASEPRAZOECONECT
        1,   -- BASEPARCELECONECT
        'B', -- PERFILECONECT
        'ZECOT',
        SUBSTRB(TO_CHAR(NVL(p_codvend, 0)), 1, 100)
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
        p_erro_out       := SUBSTRB(SQLCODE || ' - ' || SQLERRM, 1, 1000);
END AD_STP_ZC_INSERE_PARCEIRO;
/

-- ============================================================================
-- Permissão para o mesmo usuário Oracle configurado na aba
-- Parâmetros > Integração Sankhya ERP (executar como DBA):
--
-- GRANT EXECUTE ON JIVA.AD_STP_ZC_INSERE_PARCEIRO TO <USUARIO_ORACLE_DO_ZECOTACAO>;
--
-- Na aba Parâmetros > Cadastro de Parceiros:
--   - Modo de Integração: Automático via Procedure Oracle
--   - Nome da Procedure Oracle: JIVA.AD_STP_ZC_INSERE_PARCEIRO
-- ============================================================================
