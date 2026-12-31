#!/usr/bin/env bash
# Called only by the final manual job. No tag push and no publication.
set -euo pipefail

fail() { echo "::error::$1" >&2; exit 1; }
[[ "$GITHUB_REF" == refs/heads/main ]] || fail "Use main."
case "$GITHUB_REPOSITORY" in
  vcmb-cyclo/com_contentbuilderng) component=contentbuilderng ;;
  vcmb-cyclo/com_breezingformsng) component=breezingformsng ;;
  *) fail "Unexpected repository." ;;
esac
for user in "$GITHUB_ACTOR" "$GITHUB_TRIGGERING_ACTOR"; do
  case "$user" in
    vcmb-cyclo|gilou103|heolwennxda) ;;
    *) fail "Only project maintainers can request a draft." ;;
  esac
done
[[ "$DRAFT_RC" =~ ^[0-9]+(\.[0-9]+){2,3}-RC[1-9][0-9]*$ ]] || fail "Expected a numbered RC."
version="$(grep -oPm1 '(?<=<version>)[^<]+' "$component.xml")"
[[ "$DRAFT_RC" == "$version" ]] || fail "The requested RC must match the manifest."
tag="v$version"
api="repos/$GITHUB_REPOSITORY"
archive="build/com_${component}-$version.zip"
[[ -s "$archive" ]] || fail "Missing installation package."

# The dispatch runs the complete test matrix. Require the independent checks
# from the main push too, never a successful run from a different revision.
for workflow in build-package codeql psalm semgrep trivy; do
  result="$(gh api "$api/actions/workflows/$workflow.yml/runs?branch=main&event=push&head_sha=$GITHUB_SHA&per_page=1" \
    --jq '.workflow_runs[0] | [.head_sha, .conclusion] | join(":")')"
  [[ "$result" == "$GITHUB_SHA:success" ]] || fail "Missing, pending or failed main check: $workflow."
done
check_head() {
  local head refs
  head="$(gh api "$api/commits/main" --jq .sha)"
  [[ "$head" == "$GITHUB_SHA" ]] || fail "Main has moved."
  refs="$(gh api "$api/git/matching-refs/tags/$tag" --jq '.[].ref')"
  if grep -Fxq "refs/tags/$tag" <<<"$refs"; then fail "An RC tag already exists."; fi
}
check_head
existing="$(gh api --paginate "$api/releases?per_page=100" --jq '.[].tag_name')"
if grep -Fxq "$tag" <<<"$existing"; then fail "This version already exists. Never overwrite it."; fi

# Keep IDs, asset URLs and draft notes out of the public job output.
id=""
cleanup() {
  if [[ "$id" =~ ^[0-9]+$ ]]; then
    state="$(gh api "$api/releases/$id" --jq .draft)" || return
    if [[ "$state" == true ]]; then gh api -X DELETE "$api/releases/$id" --silent; fi
  fi
}
trap cleanup EXIT
id="$(gh api -X POST "$api/releases" -f tag_name="$tag" -f target_commitish="$GITHUB_SHA" \
  -f name="Private test $tag" -f body="Manual Joomla installation only. Tested commit $GITHUB_SHA." \
  -F draft=true -F prerelease=true --jq .id)"
[[ "$id" =~ ^[0-9]+$ ]] || fail "Draft creation failed."
[[ "$(gh api "$api/releases/$id" --jq .draft)" == true ]] || fail "Expected a draft."
asset="$(basename "$archive")"
curl --fail --silent --show-error --retry 0 -X POST -H "Authorization: Bearer $GH_TOKEN" \
  -H 'Content-Type: application/zip' --data-binary "@$archive" \
  "https://uploads.github.com/$api/releases/$id/assets?name=$asset" >/dev/null
digest="sha256:$(sha256sum "$archive" | cut -d' ' -f1)"
gh api "$api/releases/$id" | jq -e --arg tag "$tag" --arg sha "$GITHUB_SHA" \
  --arg name "$asset" --arg digest "$digest" '
  .draft and .prerelease and .tag_name == $tag and .target_commitish == $sha and
  (.assets | length == 1) and .assets[0].name == $name and
  .assets[0].state == "uploaded" and .assets[0].digest == $digest' >/dev/null
check_head
trap - EXIT
echo "Unpublished draft and installation package verified."
