-- Base de datos del Bot del Dólar.
-- Uso: mysql -u root -p < database.sql   (o importalo desde phpMyAdmin)

CREATE DATABASE IF NOT EXISTS bot_dolar
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE bot_dolar;

-- Cada chat (persona o grupo) que habló con el bot
CREATE TABLE IF NOT EXISTS usuarios (
  chat_id         BIGINT       NOT NULL,
  nombre          VARCHAR(255) NOT NULL DEFAULT '',
  resumen_hora    TIME         NULL,       -- hora del resumen diario (NULL = desactivado)
  ultimo_resumen  DATE         NULL,       -- último día en que se le mandó el resumen
  activo          TINYINT(1)   NOT NULL DEFAULT 1,  -- 0 si bloqueó al bot
  creado_en       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (chat_id)
) ENGINE=InnoDB;

-- Alertas: "avisame cuando el blue supere $X" o "si sube 2% en el día"
CREATE TABLE IF NOT EXISTS alertas (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  chat_id       BIGINT        NOT NULL,
  casa          VARCHAR(30)   NOT NULL,   -- oficial, blue, bolsa, ...
  tipo          VARCHAR(12)   NOT NULL DEFAULT 'precio',  -- 'precio' o 'porcentaje'
  operador      CHAR(1)       NOT NULL,   -- '>' sube / '<' baja / '~' cualquiera (solo porcentaje)
  valor         DECIMAL(12,2) NOT NULL,   -- precio en pesos, o porcentaje
  activa        TINYINT(1)    NOT NULL DEFAULT 1,
  creada_en     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  disparada_en  DATETIME      NULL,
  ultimo_aviso  DATE          NULL,       -- alertas por porcentaje: último día que avisó
  PRIMARY KEY (id),
  KEY idx_activas (activa, casa),
  CONSTRAINT fk_alertas_usuario FOREIGN KEY (chat_id)
    REFERENCES usuarios (chat_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Historial de cotizaciones (para calcular la variación contra el día anterior)
CREATE TABLE IF NOT EXISTS cotizaciones (
  id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  casa           VARCHAR(30)   NOT NULL,
  compra         DECIMAL(12,2) NULL,
  venta          DECIMAL(12,2) NOT NULL,
  registrada_en  DATETIME      NOT NULL,
  PRIMARY KEY (id),
  KEY idx_casa_fecha (casa, registrada_en)
) ENGINE=InnoDB;

-- Estado interno del bot (por ejemplo, el último mensaje procesado)
CREATE TABLE IF NOT EXISTS estado (
  clave  VARCHAR(50)  NOT NULL,
  valor  VARCHAR(255) NOT NULL,
  PRIMARY KEY (clave)
) ENGINE=InnoDB;
