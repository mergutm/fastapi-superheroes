CREATE DATABASE IF NOT EXISTS universidad;
USE universidad;

CREATE TABLE estudiantes (
    matricula VARCHAR(10) PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    carrera VARCHAR(60) NOT NULL,
    semestre TINYINT UNSIGNED NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE
);

INSERT INTO estudiantes (matricula, nombre, apellido, carrera, semestre, email) VALUES
('2024000101', 'Ana',      'García',     'Ingeniería en Sistemas',  1, 'ana.garcia@uni.edu'),
('2024000102', 'Luis',     'Hernández',  'Ingeniería Civil',       2, 'luis.hernandez@uni.edu'),
('2024000103', 'María',    'López',      'Medicina',               3, 'maria.lopez@uni.edu'),
('2024000104', 'Carlos',   'Martínez',   'Derecho',                4, 'carlos.martinez@uni.edu'),
('2024000105', 'Sofía',    'Ramírez',    'Arquitectura',           2, 'sofia.ramirez@uni.edu'),
('2024000106', 'Diego',    'Torres',     'Ingeniería en Sistemas', 5, 'diego.torres@uni.edu'),
('2024000107', 'Valentina','Flores',     'Psicología',             1, 'valentina.flores@uni.edu'),
('2024000108', 'Javier',   'Morales',    'Administración',         6, 'javier.morales@uni.edu'),
('2024000109', 'Camila',   'Vargas',     'Medicina',               4, 'camila.vargas@uni.edu'),
('2024000110', 'Andrés',   'Castillo',   'Ingeniería en Sistemas', 3, 'andres.castillo@uni.edu');
