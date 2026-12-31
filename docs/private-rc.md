# Private RC downloads for maintainers

For ordinary development only. The repository, commits and Actions logs are public. Use a private workspace for confidential work. See [SECURITY.md](../SECURITY.md).

1. Agree on a numbered RC, update the manifest, matching version metadata and changelogs, and merge the reviewed PR after CI succeeds. Wait for all five push workflows on main.
2. As vcmb-cyclo, gilou103 or heolwennxda, open Actions → Test and Build Package → Run workflow on main. Set draft_rc to the exact version without v. Leave stable publication off.
3. Alternatively replace VERSION in this command with the approved manifest version, for example 6.1.99-RC1.

```sh
gh workflow run build-package.yml --repo vcmb-cyclo/com_contentbuilderng --ref main -f draft_rc=VERSION
```

4. Follow the manual run. It runs the full package test suite, checks independent scans for the same main commit and compares the rebuilt files. A failed, missing or pending check blocks the draft. If main changes, review the new commit first.
5. Sign in with write access and open Releases → Draft to download the ZIP manually. Never click Publish release or push the RC tag. Do not send the draft URL to public issues. Existing drafts are never overwritten.
6. Use a separately approved stable release for Joomla updates. Remove obsolete drafts after stable publication.

Codex and Claude must run the same command under the requesting maintainer's account, verify the run and draft asset and leave the stable feed untouched. Do not generate an RC number or create a draft without an explicit request.
