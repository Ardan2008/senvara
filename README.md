# SENVARA

**AI-powered business management platform for Indonesian Micro, Small,
and Medium Enterprises (MSMEs).**

SENVARA helps business owners manage day-to-day operations and turn
business data into actionable insights. It combines operational tools
with an AI assistant while keeping important business decisions under
the owner's control.

> **Project status:** Development / competition project. Deployment and
> public demo details should be added when the application is publicly
> available.

## Key Features

-   **Business dashboard** --- review business performance and
    operational summaries.
-   **Product and category management** --- organize products,
    categories, prices, and stock information.
-   **Sales management** --- record and review sales transactions.
-   **Expense management** --- track business expenses.
-   **Inventory monitoring** --- monitor stock levels and identify
    low-stock products.
-   **AI business assistant** --- ask questions about business
    performance and use supported tools to retrieve business insights.
-   **AI recommendations** --- review suggestions generated from
    business information.
-   **Human-approved AI actions** --- AI can propose selected changes,
    while the business owner retains control over approval.
-   **Approval requests** --- review and manage proposed product
    adjustments.
-   **Platform monitoring** --- authorized platform roles can view
    aggregate platform information; platform management permissions are
    role-restricted.

Feature availability may depend on the authenticated role and the
current application configuration.

## Technology Stack

### Backend

-   PHP 8.4
-   Laravel 12
-   MySQL / MariaDB
-   JWT authentication
-   Google Gemini API for AI capabilities

### Frontend

-   Vue 3
-   TypeScript
-   Vite
-   Tailwind CSS 4
-   shadcn-vue and Reka UI
-   Pinia
-   Vue Router
-   Axios
-   Lucide Icons
-   GSAP
-   Lenis Provider

## Repository Structure

```text
senvara/
|-- Backend/          # Laravel API
|-- Frontend/         # Vue 3 application
|-- Documentation/    # Internal project documentation
|-- .gitignore
`-- README.md
```

## Prerequisites

Install the following before setting up the project:

-   PHP 8.4 or a compatible version supported by the backend
    dependencies
-   Composer
-   Node.js and npm
-   MySQL or MariaDB
-   Git
-   A Google Gemini API key if you want to use AI-powered features

You may also need the PHP extensions required by Laravel and the
packages listed in `Backend/composer.json`.

## Getting Started

The backend and frontend are separate applications. Run the commands
below from the repository root unless a command specifies another
directory.

### 1. Clone the repository

``` bash
git clone https://github.com/Ardan2008/senvara.git
cd senvara
```

### 2. Set up the backend

``` bash
cd Backend
composer install
```

Create a local environment file:

``` bash
cp .env.example .env
```

On Windows PowerShell, use:

``` powershell
Copy-Item .env.example .env
```

Edit `Backend/.env` and configure the database connection and the other
variables documented in `Backend/.env.example`. Configure the AI
provider key if you intend to use AI features.

Generate the Laravel application key:

``` bash
php artisan key:generate
```

Configure the database, create the database if it does not already
exist, and run migrations:

``` bash
php artisan migrate
```

If the project provides a dedicated seeder for provisioning the platform
owner or demo data, follow the corresponding project instructions. Do
not assume that production or personal demo credentials are included in
the repository.

Start the backend development server:

``` bash
php artisan serve
```

By default, Laravel serves the API at `http://127.0.0.1:8000`.

### 3. Set up the frontend

Open a second terminal from the repository root:

``` bash
cd Frontend
npm install
```

Create the local frontend environment file if the project uses one:

``` powershell
Copy-Item .env.example .env.local
```

If `Frontend/.env.example` is not present, create `Frontend/.env.local`
only when needed and use the variable name documented by the frontend
configuration. Set the API base URL to the backend API address, for
example:

``` dotenv
VITE_API_BASE_URL=http://127.0.0.1:8000/api
```

Start the frontend development server:

``` bash
npm run dev
```

Vite will print the local frontend URL in the terminal (commonly
`http://localhost:5173`).

### 4. Build the frontend

To run the TypeScript checks and create a production build:

``` bash
npm run build
```

### 5. Run backend tests

From the `Backend` directory:

``` bash
php artisan test
```

## Usage Example

1.  Start the backend and frontend development servers.
2.  Open the frontend URL printed by Vite.
3.  Sign in with an account provisioned for the appropriate application
    role.
4.  Business owners can manage products, sales, expenses, inventory, and
    review AI-generated insights.
5.  Review AI-proposed changes in the approval area before applying
    them.

The exact screens and available actions depend on the account role and
its permissions.

## Demo Access

Demo credentials are intentionally **not committed to this repository**.

For an evaluation or demonstration, provide credentials through a secure
channel or publish a dedicated demo environment with accounts and sample
data prepared for reviewers.

  -----------------------------------------------------------------------------------------------------
  Role                                Demo access
  ----------------------------------- -----------------------------------------------------------------
  Business Owner                      `[Provide demo account through a secure channel]`

  Platform Owner                      `[Provide demo account through a secure channel]`

  Platform Admin                      `[Provide demo account through a secure channel, if available]`
  -----------------------------------------------------------------------------------------------------

Never place real passwords, API keys, JWT secrets, database passwords,
or private tokens in this README or in Git history.

## Environment Variables

Use the example environment files as the source of truth for the exact
variable names and defaults:

-   `Backend/.env.example` --- Laravel application, database,
    authentication, and AI provider configuration.
-   `Frontend/.env.example` --- frontend build-time configuration, if
    provided.

At minimum, configure the backend application key, database connection,
and any credentials required by enabled integrations. Configure the
frontend API base URL to point to the backend API.

Local environment files such as `.env`, `.env.local`, and other
secret-bearing environment files must remain untracked.

## Security Notes

-   Do not commit `.env` files, API keys, passwords, JWT secrets, or
    personal access tokens.
-   Do not commit dependency directories such as `Backend/vendor/` or
    `Frontend/node_modules/`.
-   Do not commit generated build output or runtime caches unless a
    deployment workflow explicitly requires them.
-   Keep demo accounts separate from personal or production accounts.
-   Review role permissions before exposing a deployment publicly.

## License

**License: Not yet specified.**

Add a `LICENSE` file and update this section before distributing the
project under an open-source license. Until then, do not assume that the
repository grants permission to reuse, modify, or redistribute the
source code.

## Acknowledgments

SENVARA is built with the support of the open-source ecosystem,
including Laravel, Vue.js, Vite, Tailwind CSS, shadcn-vue, Reka UI,
Pinia, Axios, and Lucide. AI capabilities use the Google Gemini API.
