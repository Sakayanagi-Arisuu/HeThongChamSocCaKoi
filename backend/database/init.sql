CREATE DATABASE IF NOT EXISTS koi_care_system;
USE koi_care_system;

-- Bảng người dùng (gộp Account + User + Role)
CREATE TABLE Users (
    UserID INT AUTO_INCREMENT PRIMARY KEY,
    FullName VARCHAR(100),
    Email VARCHAR(100) UNIQUE NOT NULL,
    PasswordHash VARCHAR(255),
    Username VARCHAR(50) NOT NULL,
    Phone VARCHAR(20),
    Address VARCHAR(255),
    Role ENUM('Admin', 'Shop', 'Customer') DEFAULT 'Customer',
    AuthProvider ENUM('local', 'google', 'facebook', 'github') DEFAULT 'local',
    ProviderID VARCHAR(255),
    AvatarURL VARCHAR(255)          -- hình đại diện người dùng
);

-- Bảng loại sản phẩm
CREATE TABLE Category (
    CategoryID INT AUTO_INCREMENT PRIMARY KEY,
    CategoryName VARCHAR(100) NOT NULL
);

-- Bảng sản phẩm
CREATE TABLE Product (
    ProductID INT AUTO_INCREMENT PRIMARY KEY,
    CategoryID INT,
    Name VARCHAR(100) NOT NULL,
    Description TEXT,
    Price DECIMAL(10,2) NOT NULL,
    Stock INT DEFAULT 0,
    ImageURL VARCHAR(255),         -- hình sản phẩm
    FOREIGN KEY (CategoryID) REFERENCES Category(CategoryID)
);

-- Bảng đơn hàng
CREATE TABLE Orders (
    OrderID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    TotalAmount DECIMAL(10,2),
    Status VARCHAR(50) DEFAULT 'Pending',
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
);

-- Bảng chi tiết đơn hàng
CREATE TABLE OrderDetail (
    OrderDetailID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID INT,
    ProductID INT,
    Quantity INT,
    UnitPrice DECIMAL(10,2),
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID),
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID)
);

-- Bảng thanh toán
CREATE TABLE Payment (
    PaymentID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    OrderID INT,
    PaymentDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    PaymentMethod VARCHAR(50),
    PaymentStatus VARCHAR(50) DEFAULT 'Pending',
    Amount DECIMAL(10,2),
    FOREIGN KEY (UserID) REFERENCES Users(UserID),
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID)
);

-- Bảng hồ cá
CREATE TABLE Pond (
    PondID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    PondName VARCHAR(100) NOT NULL,
    Volume DECIMAL(10,2),
    Depth DECIMAL(5,2),
    Type VARCHAR(50),a
    CreatedAt DATE,a
    Notes TEXT,
    ImageURL VARCHAR(255),
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
);


-- Bảng cá Koi
CREATE TABLE KoiFish (
    FishID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT,
    Name VARCHAR(100),
    Age INT,
    Length DECIMAL(5,2),
    Weight DECIMAL(5,2),
    Color VARCHAR(100),
    HealthStatus VARCHAR(100),
    ImageURL VARCHAR(255),         -- hình cá
    FOREIGN KEY (PondID) REFERENCES Pond(PondID)
);

-- Bảng lịch cho ăn
CREATE TABLE FeedingSchedule (
    FeedID INT AUTO_INCREMENT PRIMARY KEY,
    FishID INT,
    FeedTime DATETIME,
    FoodType VARCHAR(100),
    Amount DECIMAL(5,2),
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID)
);

-- Bảng thông số nước
CREATE TABLE WaterParameter (
    ParameterID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT,
    RecordedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    pH DECIMAL(3,1),
    Temperature DECIMAL(4,1),
    Ammonia DECIMAL(4,2),
    Nitrate DECIMAL(4,2),
    FOREIGN KEY (PondID) REFERENCES Pond(PondID)
);

-- Bảng tính toán lượng muối
CREATE TABLE SaltCalculation (
    SaltID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT,
    DateCalculated DATETIME DEFAULT CURRENT_TIMESTAMP,
    SaltRequired DECIMAL(8,2),
    Note TEXT,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID)
);

-- Bảng tin tức
CREATE TABLE News (
    NewsID INT AUTO_INCREMENT PRIMARY KEY,
    Title VARCHAR(255),
    Content TEXT,
    Author VARCHAR(100),
    PublishedDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    Category VARCHAR(100),
    ImageURL VARCHAR(255)          -- hình tin tức
);

-- Bảng AI phân tích
CREATE TABLE AI_Analysis (
    AnalysisID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    FishID INT,
    AnalysisType VARCHAR(50),
    Result TEXT,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID),
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID)
);

-- Bảng lịch sử chat AI
CREATE TABLE ChatHistory (
    ChatID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    Message TEXT,
    Response TEXT,
    SentAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
);
