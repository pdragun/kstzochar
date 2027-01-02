# Tests

Read before writing or changing tests. `AGENTS.md` has the rules most changes need.

- **Tests** (`tests/Controller/`) are functional `WebTestCase`s. Data providers are static methods wired with `#[DataProvider]` attributes; `phpunit.xml.dist` fails the run on notices and warnings from `src/`, and on every deprecation, also an indirect one (`--display-deprecations` lists them). A git-ignored `phpunit.xml` in the checkout overrides that file, so delete it when the tests pass locally but fail on GitHub. They check status codes (200, 404 via data providers, 302 redirects to login for admin routes) and assert Slovak text from the fixtures using CSS and XPath selectors.
- **After `task build`**, run `task npm -- run dev` before the tests: two tests of `CookiesController` fail on the hashed file names of the production assets.
