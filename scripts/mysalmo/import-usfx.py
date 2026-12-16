"""Extract Psalms from licensed eBible USFX archives. Only whitespace is normalized."""
import argparse
from pathlib import Path
import json
import re
import xml.etree.ElementTree as ET
from zipfile import ZipFile

def extract(archive, source_id):
    with ZipFile(archive) as source:
        root = ET.fromstring(source.read(f'{source_id}_usfx.xml'))
    book = next(book for book in root.iter('book') if book.get('id') == 'PSA')
    psalms = {}
    chapter, verse = None, None
    def append(text):
        if verse is not None and text:
            psalms[chapter][verse].append(text)
    def walk(element):
        nonlocal chapter, verse
        tag = element.tag
        if tag == 'c':
            chapter, verse = element.attrib['id'], None
            psalms[chapter] = {}
        elif tag == 'v':
            verse = element.attrib['id']
            assert re.fullmatch(r'[0-9]+(?:-[0-9]+)?', verse)
            psalms[chapter][verse] = []
        elif tag == 've':
            verse = None
        elif tag not in {'f','x','s','d','id','h','toc','cl'} and element.get('sfm') not in {'r','mt','ms','mr'}:
            append(element.text)
            for child in element:
                walk(child)
                append(child.tail)
    walk(book)
    assert list(map(int, psalms)) == list(range(1, 151))
    output = {chapter: {verse: ' '.join(''.join(parts).split()) for verse, parts in verses.items()}
              for chapter, verses in psalms.items()}
    assert all(verses and all(verses.values()) for verses in output.values())
    return output

if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('source', type=Path)
    parser.add_argument('target', type=Path)
    args = parser.parse_args()
    for language, code in [('es','spaonbv'), ('en','engbsb')]:
        psalms = extract(args.source/f'{code}.zip', code)
        (args.target/f'{language}.json').write_text(json.dumps(psalms, ensure_ascii=False, separators=(',', ':'))+'\n', encoding='utf-8')
        print(f'{language}: 150 psalms, {sum(map(len, psalms.values()))} entries')
