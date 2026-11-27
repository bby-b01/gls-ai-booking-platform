CREATE TABLE contacts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tidio_contact_id VARCHAR(100),
  name VARCHAR(100),
  email VARCHAR(150) UNIQUE,
  phone VARCHAR(50),
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE conversations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tidio_conversation_id VARCHAR(100),
  contact_id INT,
  status ENUM('open','closed') DEFAULT 'open',
  last_message_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
);

CREATE TABLE messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT,
  direction ENUM('in','out') NOT NULL,
  message_text TEXT,
  raw_payload JSON,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
);

CREATE TABLE requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT,
  contact_id INT,
  lodge VARCHAR(150),
  room_type VARCHAR(150),
  booking_start DATE,
  booking_end DATE,
  additional_information TEXT,
  request_type ENUM('booking','question','complaint','other') DEFAULT 'booking',
  status ENUM('new','open','pending','closed') DEFAULT 'new',
  priority ENUM('low','medium','high') DEFAULT 'medium',
  assigned_to INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES conversations(id),
  FOREIGN KEY (contact_id) REFERENCES contacts(id)
);

CREATE TABLE employees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','agent') DEFAULT 'agent',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);