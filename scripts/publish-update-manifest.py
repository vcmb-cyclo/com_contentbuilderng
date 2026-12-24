#!/usr/bin/env python3
"""Publish the verified release in its Joomla stability channel."""

import copy
from pathlib import Path
import re
import sys
import xml.etree.ElementTree as ET


def publish(path, version, url, checksum):
    if not re.fullmatch(r"\d+\.\d+\.\d+(?:\.\d+)?(?:-RC\d+)?", version):
        raise ValueError("Invalid release version")
    if not re.fullmatch(r"[a-f0-9]{64}", checksum):
        raise ValueError("Invalid release SHA-256")
    expected_url = (
        "https://github.com/vcmb-cyclo/com_contentbuilderng/releases/download/"
        f"v{version}/com_contentbuilderng-{version}.zip"
    )
    if url != expected_url:
        raise ValueError("Download URL does not match the release version")

    tree = ET.parse(path)
    root = tree.getroot()
    stable = next((entry for entry in root.findall("update") if entry.findtext("tags/tag") == "stable"), None)
    if root.tag != "updates" or stable is None:
        raise ValueError("The published stable update entry is missing")

    is_rc = "-RC" in version
    entry = copy.deepcopy(stable)
    entry.find("version").text = version
    entry.find("downloads/downloadurl").text = url
    entry.find("downloads/sha256").text = checksum
    entry.find("tags/tag").text = "rc" if is_rc else "stable"

    for existing in list(root):
        if existing.findtext("tags/tag") == "rc" or not is_rc:
            root.remove(existing)
    root.append(entry)
    ET.indent(tree, space="\t")
    tree.write(path, encoding="UTF-8", xml_declaration=True)
    with Path(path).open("a", encoding="utf-8") as output:
        output.write("\n")


if __name__ == "__main__":
    if len(sys.argv) != 5:
        raise SystemExit("Usage: publish-update-manifest.py manifest.xml version download-url sha256")
    publish(*sys.argv[1:])
