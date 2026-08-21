# Notice

This library is an independent PHP port of the FSRS-6 spaced-repetition
scheduling algorithm. No source code was copied from any existing
implementation; the scheduling formulas were implemented from the published
algorithm description and cross-checked line-by-line against the reference
implementation for correctness (see below). The reference-vector tests in
`tests/Unit/ReferenceVectorsTest.php` also reuse fixed input/output pairs
taken from that project's own test suite, to guard against regressions.

## Acknowledgements

FSRS was created by Jarrett Ye and is maintained by the
[Open Spaced Repetition](https://github.com/open-spaced-repetition)
community. This library would not exist without their published algorithm,
research, and open-source reference implementations. Thank you.

## Reference implementation

- https://github.com/open-spaced-repetition/py-fsrs (MIT License,
  Copyright (c) 2022 Open Spaced Repetition)
- https://github.com/open-spaced-repetition/awesome-fsrs/wiki/The-Algorithm

py-fsrs's MIT license text is reproduced below in full, per its terms, since
its test fixtures and algorithm structure informed this port even though no
code was copied verbatim.

```
MIT License

Copyright (c) 2022 Open Spaced Repetition

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```
