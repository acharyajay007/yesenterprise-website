"""Refresh factual catalogue evidence; never infer stock, SKUs or size combinations."""

import argparse
import concurrent.futures
import datetime
import hashlib
import json
import re
import urllib.error
import urllib.request
from pathlib import Path

from bs4 import BeautifulSoup
from pypdf import PdfReader


ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "website" / "database" / "seeders" / "data"


def fetch(url):
    request = urllib.request.Request(url, headers={"User-Agent": "YesEnterprise-CatalogueResearch/1.0"})
    try:
        with urllib.request.urlopen(request, timeout=35) as response:
            body = response.read(25_000_001)
            if len(body) > 25_000_000:
                raise ValueError("Source exceeds research size limit")
            return {"status": response.status, "final_url": response.url, "body": body}
    except (urllib.error.URLError, TimeoutError) as error:
        return {"error": str(error)}


def sun_facts(body):
    soup = BeautifulSoup(body, "html.parser")
    title = soup.find("h1")
    product = soup.select_one(".product") or soup
    text = product.get_text(" ", strip=True)
    facts = []
    for label, pattern, unit in [
        ("width", r"Width\s*[:–-]\s*([\d., /]+)\s*(?:MTR|meters?|metres?)\b", " m"),
        ("length", r"Length\s*[:–-]\s*(\d+(?:\.\d+)?)\s*(?:MTR|meters?|metres?)\b", " m"),
        ("weight", r"(?:Weight|GSM)\s*[:–-]\s*(?:\d+\s*mic(?:rons?)?\s*,\s*)?(\d+(?:\.\d+)?)\s*(?:gsm|g/m2)\b", " gsm"),
    ]:
        values = set(re.findall(pattern, text, re.I))
        if len(values) == 1:
            facts.append({"label": label, "value": next(iter(values)).strip() + unit})
    for item in product.select("li"):
        line = item.get_text(" ", strip=True)
        if re.match(r"Printable\s*[:–-]", line, re.I):
            inks = [name for name, pattern in [
                ("Eco-solvent", r"\beco[\s-]*solvent\b"), ("Solvent", r"(?<!eco-)(?<!eco )\bsolvent\b"),
                ("Latex", r"\blatex\b"), ("UV", r"\buv\b"), ("Dye", r"\bdye\b"), ("Pigment", r"\bpigment\b"),
            ] if re.search(pattern, line, re.I)]
            if inks:
                facts.append({"label": "ink_systems", "value": ", ".join(inks)})
    name = title.get_text(" ", strip=True) if title else None
    finishes = [value for value in ["Gloss", "Matt"] if name and re.search(r"\b" + value + r"\b", name, re.I)]
    if finishes:
        facts.append({"label": "finish", "value": " / ".join(finishes)})
    return name, facts


def colour_facts(pdf):
    result = {}
    reader = PdfReader(pdf)
    # These are the labelled, model-specific colour-chart pages, not family claims.
    for index in [16, 17, 18]:
        lines = reader.pages[index].extract_text(extraction_mode="layout").splitlines()
        for i, line in enumerate(lines[:-1]):
            for match in re.finditer(r"\b(?:LA|LC|LT)\d[A-Z0-9]{3,}\b", line):
                colour = lines[i + 1][match.start():match.start() + 30].strip()
                if re.fullmatch(r"[A-Za-z][A-Za-z /-]{1,28}", colour) and colour not in [
                    "Series", "Opaque Polymeric Calendered", "Opaque Cast", "Opaque Monomeric Calendered",
                ]:
                    result.setdefault(match.group(), set()).add(colour)
    return {code: next(iter(values)) for code, values in result.items() if len(values) == 1}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--lx-catalogue", type=Path, required=True, help="Local copy of the official 2025 VIZUON PDF")
    args = parser.parse_args()
    supplier = json.loads((DATA / "supplier-products.json").read_text(encoding="utf-8"))
    catalogue = json.loads((DATA / "catalogue.json").read_text(encoding="utf-8"))
    rows = {p["slug"]: {"name": p["title"], "source": p["source_url"], "scope": p["note"]} for p in supplier["products"]}
    for p in catalogue["products"]:
        rows.setdefault(p["id"], {"name": p["name"], "source": p["source"], "scope": "existing"})
    urls = sorted({row["source"] for row in rows.values() if row["source"]})
    # PDFs already have preserved model references. Do not copy entire documents into Git.
    urls = [url for url in urls if not url.lower().endswith(".pdf")]
    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
        responses = dict(zip(urls, pool.map(fetch, urls)))
    colours = colour_facts(args.lx_catalogue)
    today = datetime.date.today().isoformat()
    ledger = {}
    for url, response in responses.items():
        ledger[url] = {"checked_on": today, **{k: v for k, v in response.items() if k != "body"}}
        if "body" in response:
            ledger[url]["sha256"] = hashlib.sha256(response["body"]).hexdigest()
    for row in rows.values():
        row["facts"] = []
        response = responses.get(row["source"], {})
        if "body" in response and "sunsignandtechnologies.com/product/" in row["source"]:
            name, facts = sun_facts(response["body"])
            if name:
                row["name"] = name
                row["facts"] = facts
            if row["source"] in [
                "https://sunsignandtechnologies.com/product/signtek-led-power-supply/",
                "https://sunsignandtechnologies.com/product/signtek-led-power-supply-2/",
            ]:
                text = BeautifulSoup(response["body"], "html.parser").get_text(" ", strip=True)
                for enclosure in ["Rainproof", "Waterproof"]:
                    if re.search(r"\b" + enclosure + r"\b", text, re.I):
                        row["facts"].append({"label": "enclosure", "value": enclosure})
                ratings = set(re.findall(r"\bIP\s*[-–]?\s*(6[57])\b", text, re.I))
                if len(ratings) == 1:
                    row["facts"].append({"label": "ip_rating", "value": "IP" + next(iter(ratings))})
                watts = sorted({int(w) for w in re.findall(r"\b(\d+)\s*W\b", text)}, key=int)
                if watts:
                    row["facts"].append({"label": "power_options", "value": ", ".join(str(w) + " W" for w in watts)})
        code = re.sub(r"^LX VIZUON\s+", "", row["name"] or "")
        if code in colours and row["scope"] == "globalCatalogue":
            row["facts"].append({"label": "colour", "value": colours[code]})
    pdf_url = "https://img.lxhausys.com/2024/content/files/202506171637/2025%20VIZUON%20Catalog.pdf"
    ledger[pdf_url] = {"document": "2025 VIZUON catalogue", "sha256": hashlib.sha256(args.lx_catalogue.read_bytes()).hexdigest(),
                       "scope": "Model-specific colour chart; not Indian stock or exhaustive series options"}
    result = {"sources": ledger, "products": rows}
    target = DATA / "product-evidence.json"
    target.write_text(json.dumps(result, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({"products": len(rows), "sources_checked": len(responses),
                      "source_failures": sum("error" in r for r in responses.values()),
                      "products_with_new_facts": sum(bool(r["facts"]) for r in rows.values()),
                      "colour_codes": len(colours)}))


if __name__ == "__main__":
    main()
