## BigSix - Room Rental Management System - Backend

### Technology Stack
- Laravel 10
- MySQL
- Laravel Sanctum for API authentication

### Installation

1. Install dependencies:
```bash
composer install
```

2. Copy environment file:
```bash
copy .env.example .env
```

3. Generate application key:
```bash
php artisan key:generate
```

4. Configure database in `.env` file:
```
DB_DATABASE=sql_bigsix_ttcn
DB_USERNAME=root
DB_PASSWORD=your_password
```

5. Import the SQL file `../sql_bigsix_ttcn.sql` using phpMyAdmin's Import tab
or the MySQL client. The file creates and selects `sql_bigsix_ttcn`, and includes
the schema built from this checkout's migrations, migration history and three
development accounts from `DatabaseSeeder`. It contains no existing application
data. Import into an empty database;
the script intentionally does not drop existing tables.

If starting with a new, empty database instead of importing the SQL file, run:
```bash
php artisan migrate --seed
```

After changing `.env`, clear the cached database configuration:
```bash
php artisan config:clear
```

The default users below are included in the SQL file. Change their passwords
before using the application outside development. Other business tables start
empty; no old rooms, bookings, sessions, OTP requests or personal data are copied.

### Database schema source

The installation SQL contains exactly these 8 tables:
- `users`, `rooms`, `bookings`: accounts, listings and rental requests.
- `pending_registrations`: registrations waiting for email OTP.
- `owner_registration_requests`: landlord/broker approval requests.
- `personal_access_tokens`, `password_reset_tokens`: Laravel auth support.
- `migrations`: migration history (10 project migrations plus Sanctum's migration).

Images and utilities are JSON fields in `rooms`. Tenant details are stored in
`bookings.notes` by the current UI; `rental_months` is an API input used to compute
`end_date`, not a separate column. Favorites and display preferences use browser
storage. Wallet, commission, project and deposit tables are not used by this
checkout and are not included. The table names match the supplied 8-table SQL.
`password_reset_tokens` is retained to match that file and Laravel auth config.
OTP email runs synchronously (`sync`); no `jobs` / `failed_jobs` tables or
queue worker are required. Failed email delivery is logged by the job failure
handler. Render configuration also uses synchronous delivery.

To rebuild the SQL from source, from the project root run:
```bash
php backend/database/export_bigsix.php
```
This command creates two isolated temporary databases, runs migrations and the
seeder, verifies the generated SQL by importing it, then removes only its own
temporary databases. It never reads or overwrites the configured application
database. The configured MySQL user needs CREATE/DROP DATABASE permission.

If `sql_bigsix_ttcn` already contains the earlier copied database, do not import
this installation script over it. Back up that database first and use a new empty
installation. Generating the SQL does not reset the running database.

6. Start the development server:
```bash
php artisan serve
```

The API will be available at `http://localhost:8000`

### Default Users
- Admin: admin@bigsix.com / password
- Saler: saler@bigsix.com / password
- User: user@bigsix.com / password

### API Endpoints

#### Authentication
- POST `/api/register` - Register new user
- POST `/api/login` - Login
- POST `/api/logout` - Logout (authenticated)
- GET `/api/me` - Get current user (authenticated)

#### Rooms
- GET `/api/rooms` - List all available rooms (public)
- GET `/api/rooms/{id}` - Get room details (public)
- POST `/api/rooms` - Create room (saler/admin only)
- PUT `/api/rooms/{id}` - Update room (owner/admin)
- DELETE `/api/rooms/{id}` - Delete room (owner/admin)
- GET `/api/my-rooms` - Get owner's rooms (saler/admin)

#### Bookings
- GET `/api/bookings` - List bookings (role-based)
- POST `/api/bookings` - Create booking (authenticated)
- GET `/api/bookings/{id}` - Get booking details
- PUT `/api/bookings/{id}` - Update booking status (owner/admin)
- DELETE `/api/bookings/{id}` - Delete booking

#### Users
- GET `/api/users` - List all users (admin only)
- GET `/api/users/{id}` - Get user details
- PUT `/api/users/{id}` - Update user (self/admin)
- DELETE `/api/users/{id}` - Delete user (admin only)

### User Roles
- **Admin**: Full access to all features
- **Saler**: Can create and manage rooms, manage bookings for their rooms
- **User**: Can browse rooms and create bookings
