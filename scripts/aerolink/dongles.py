"""The RTL-SDRs on this Pi, by index and serial number (librtlsdr; none of them is opened).

AL1_FAKE_RTLSDR="maker|model|serial;..." replaces the hardware (tests)."""
import ctypes
import ctypes.util
import os


def devices():
    fake = os.environ.get('AL1_FAKE_RTLSDR')
    if fake is not None:
        rows = [tuple(d.split('|')) for d in fake.split(';') if d]
    else:
        try:
            lib = ctypes.CDLL(ctypes.util.find_library('rtlsdr') or 'librtlsdr.so.0')
        except OSError:
            return []
        lib.rtlsdr_get_device_count.restype = ctypes.c_uint32
        rows = []
        for i in range(lib.rtlsdr_get_device_count()):
            b = [ctypes.create_string_buffer(256) for _ in range(3)]
            if lib.rtlsdr_get_device_usb_strings(ctypes.c_uint32(i), *b) != 0:
                for x in b:
                    x.value = b''
            rows.append(tuple(x.value.decode(errors='replace').strip() for x in b))
    return [{'index': i, 'maker': m, 'model': p, 'serial': s} for i, (m, p, s) in enumerate(rows)]
