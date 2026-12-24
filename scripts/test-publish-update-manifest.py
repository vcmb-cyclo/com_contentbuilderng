#!/usr/bin/env python3
"""Check release publication preserves the correct Joomla update channels."""

from pathlib import Path
import runpy
import tempfile
import unittest
import xml.etree.ElementTree as ET

publish = runpy.run_path(str(Path(__file__).with_name("publish-update-manifest.py")))["publish"]


class UpdateChannelPublicationTest(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.path = Path(self.directory.name) / "updates.xml"
        root = ET.parse(Path(__file__).parent.parent / "com_contentbuilderng_update.xml").getroot()
        self.stable = next(entry for entry in root if entry.findtext("tags/tag") == "stable")
        only_stable = ET.Element("updates")
        only_stable.append(self.stable)
        ET.ElementTree(only_stable).write(self.path)

    def release(self, version):
        url = f"https://github.com/vcmb-cyclo/com_contentbuilderng/releases/download/v{version}/com_contentbuilderng-{version}.zip"
        publish(self.path, version, url, "a" * 64)
        return ET.parse(self.path).getroot()

    def test_rc_keeps_the_stable_release_and_its_download(self):
        root = self.release("6.1.23-RC1")
        self.assertEqual(len(root), 2)
        self.assertEqual(ET.tostring(root[0]).split(), ET.tostring(self.stable).split())
        self.assertEqual(root[1].findtext("version"), "6.1.23-RC1")
        self.assertEqual(root[1].findtext("tags/tag"), "rc")
        self.assertEqual(root[1].findtext("downloads/sha256"), "a" * 64)

    def test_next_rc_replaces_only_the_previous_rc(self):
        self.release("6.1.23-RC1")
        root = self.release("6.1.23-RC2")
        self.assertEqual(len(root), 2)
        self.assertEqual(root[0].findtext("version"), self.stable.findtext("version"))
        self.assertEqual(root[1].findtext("version"), "6.1.23-RC2")

    def test_stable_release_replaces_the_previous_stable_and_rc(self):
        self.release("6.1.23-RC1")
        root = self.release("6.1.23")
        self.assertEqual(len(root), 1)
        self.assertEqual(root[0].findtext("version"), "6.1.23")
        self.assertEqual(root[0].findtext("tags/tag"), "stable")


if __name__ == "__main__":
    unittest.main()
