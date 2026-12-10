# GEOFlow Agent Instructions

Before working in this repository, read and follow [the project rules](docs/agent-config/AGENTS.md).

This repository is a **private** derivative of the open-source upstream `yaojingang/GEOFlow`. Nothing is contributed back: never push to `origin`, never open a pull request against the upstream repository, and never merge into upstream `main`. Upstream commits are fetched only to cherry-pick fixes and features into the local line.

Those rules include the maintainer's “提交” instruction: review and commit the current task to the local private branch (`dev-local`), using pathspec-limited commits that leave other concurrent sessions' uncommitted work untouched. Pushing to the `myfork` backup remote, upstream following (cherry-picks), production deploys and database operations each require their own explicit authorization.
