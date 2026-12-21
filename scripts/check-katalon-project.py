from pathlib import Path
import re
import xml.etree.ElementTree as xml


project = Path(__file__).resolve().parents[1] / "katalon"
assert xml.parse(project / "ISCP.prj").getroot().tag == "Project"

cases = {}
for path in sorted((project / "Test Cases").glob("*.tc")):
    case = xml.parse(path).getroot()
    assert case.tag == "TestCaseEntity" and case.findtext("name") == path.stem
    scripts = list((project / "Scripts" / path.stem).glob("Script*.groovy"))
    assert len(scripts) == 1, path
    scenario = re.search(r".runCase[(]'([^']+)'[)]", scripts[0].read_text(encoding="utf-8"))
    assert scenario, scripts[0]
    cases[path.relative_to(project).with_suffix("").as_posix()] = scenario[1]

keywords = (project / "Keywords/iscp/Workflows.groovy").read_text(encoding="utf-8")
assert set(cases.values()) == set(re.findall(r"[ ]case '([^']+)':", keywords))

profiles = {}
for path in sorted((project / "Profiles").glob("*.glbl")):
    profile = xml.parse(path).getroot()
    assert profile.findtext("name") == path.stem
    assert profile.findtext("GlobalVariableEntity/name") == "baseUrl"
    profiles[path.stem] = profile
assert sum(node.findtext("defaultProfile") == "true" for node in profiles.values()) == 1

suite_files = {}
collections = []
for path in sorted((project / "Test Suites").glob("*.ts")):
    document = xml.parse(path).getroot()
    assert document.findtext("name") == path.stem
    if document.tag == "TestSuiteCollectionEntity":
        collections.append(document)
        continue
    assert document.tag == "TestSuiteEntity"
    members = [child.text for child in document.findall("testCaseLink/testCaseId")]
    assert members and set(members).issubset(cases), path
    suite_files["Test Suites/" + path.stem] = members

for collection in collections:
    assert collection.findtext("executionMode") == "SEQUENTIAL"
    links = collection.findall("testSuiteRunConfigurations/TestSuiteRunConfiguration")
    assert {link.findtext("testSuiteEntity") for link in links} == set(suite_files)
    assert all(link.findtext("configuration/profileName") in profiles for link in links)

repository = project / "Object Repository" / "Workspace"
selectors = {}
for path in sorted(repository.glob("*.rs")):
    node = xml.parse(path).getroot()
    assert node.tag == "WebElementEntity" and node.findtext("name") == path.stem
    selectors[path.stem] = node.findtext("selectorCollection/entry/value")
assert all(selectors.values())
for path in (project / "Keywords").rglob("*.groovy"):
    for object_name in re.findall(r"[.]obj[(]'([^']+)'[)]", path.read_text(encoding="utf-8")):
        assert object_name in selectors, (path, object_name)

assert cases and suite_files and collections
print(f"{len(cases)} kasus, {len(suite_files)} suite, {len(collections)} koleksi, {len(profiles)} profil, {len(selectors)} objek")
