-- Run this in pgAdmin or psql
-- psql -U postgres -d hrms_db -f schema.sql

-- Tables
CREATE TABLE IF NOT EXISTS admins (
    id       SERIAL PRIMARY KEY,
    name     VARCHAR(100) NOT NULL,
    email    VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS states (
    id   SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS districts (
    id       SERIAL PRIMARY KEY,
    state_id INTEGER REFERENCES states(id),
    name     VARCHAR(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS employees (
    id          SERIAL PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150) UNIQUE NOT NULL,
    phone       VARCHAR(15) NOT NULL,
    age         INTEGER NOT NULL,
    state_id    INTEGER REFERENCES states(id),
    district_id INTEGER REFERENCES districts(id),
    gender      VARCHAR(10) NOT NULL,
    skills      TEXT DEFAULT '',
    file_path   VARCHAR(255) DEFAULT '',
    username    VARCHAR(100) UNIQUE NOT NULL,
    password    VARCHAR(255) NOT NULL,
    status      VARCHAR(10) DEFAULT 'active',
    created_at  TIMESTAMP DEFAULT NOW(),
    updated_at  TIMESTAMP DEFAULT NOW()
);

-- Views (use for SELECT)
CREATE OR REPLACE VIEW vw_employees AS
SELECT e.id, e.name, e.email, e.phone, e.age, e.gender,
       e.skills, e.file_path, e.username, e.status,
       e.state_id, e.district_id,
       s.name AS state_name,
       d.name AS district_name
FROM employees e
LEFT JOIN states   s ON e.state_id    = s.id
LEFT JOIN districts d ON e.district_id = d.id
ORDER BY e.created_at DESC;

CREATE OR REPLACE VIEW vw_dashboard_stats AS
SELECT
    COUNT(*) AS total,
    COUNT(*) FILTER (WHERE status = 'active')   AS active,
    COUNT(*) FILTER (WHERE status = 'inactive') AS inactive
FROM employees;

-- Functions (use for INSERT / UPDATE / DELETE)
CREATE OR REPLACE FUNCTION fn_add_employee(
    p_name VARCHAR, p_email VARCHAR, p_phone VARCHAR, p_age INT,
    p_state INT, p_dist INT, p_gender VARCHAR, p_skills TEXT,
    p_file VARCHAR, p_username VARCHAR, p_password VARCHAR
) RETURNS INT AS $$
DECLARE new_id INT;
BEGIN
    INSERT INTO employees (name,email,phone,age,state_id,district_id,gender,skills,file_path,username,password)
    VALUES (p_name,p_email,p_phone,p_age,p_state,p_dist,p_gender,p_skills,p_file,p_username,p_password)
    RETURNING id INTO new_id;
    RETURN new_id;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION fn_edit_employee(
    p_id INT, p_name VARCHAR, p_email VARCHAR, p_phone VARCHAR, p_age INT,
    p_state INT, p_dist INT, p_gender VARCHAR, p_skills TEXT,
    p_file VARCHAR, p_username VARCHAR, p_password VARCHAR
) RETURNS BOOLEAN AS $$
BEGIN
    IF p_password != '' THEN
        UPDATE employees SET name=p_name, email=p_email, phone=p_phone, age=p_age,
            state_id=p_state, district_id=p_dist, gender=p_gender, skills=p_skills,
            file_path = CASE WHEN p_file != '' THEN p_file ELSE file_path END,
            username=p_username, password=p_password, updated_at=NOW()
        WHERE id=p_id;
    ELSE
        UPDATE employees SET name=p_name, email=p_email, phone=p_phone, age=p_age,
            state_id=p_state, district_id=p_dist, gender=p_gender, skills=p_skills,
            file_path = CASE WHEN p_file != '' THEN p_file ELSE file_path END,
            username=p_username, updated_at=NOW()
        WHERE id=p_id;
    END IF;
    RETURN FOUND;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION fn_delete_employee(p_id INT) RETURNS BOOLEAN AS $$
BEGIN
    DELETE FROM employees WHERE id = p_id;
    RETURN FOUND;
END;
$$ LANGUAGE plpgsql;

-- Seed Data
INSERT INTO states (name) VALUES
('Tamil Nadu'),('Kerala'),('Karnataka'),('Andhra Pradesh'),('Maharashtra'),('Delhi')
ON CONFLICT DO NOTHING;

INSERT INTO districts (state_id, name) VALUES
(1,'Chennai'),(1,'Coimbatore'),(1,'Madurai'),(1,'Salem'),(1,'Trichy'),
(2,'Thiruvananthapuram'),(2,'Kochi'),(2,'Kozhikode'),
(3,'Bengaluru'),(3,'Mysuru'),(3,'Mangaluru'),
(4,'Visakhapatnam'),(4,'Vijayawada'),(4,'Guntur'),
(5,'Mumbai'),(5,'Pune'),(5,'Nagpur'),
(6,'New Delhi'),(6,'North Delhi'),(6,'South Delhi')
ON CONFLICT DO NOTHING;
