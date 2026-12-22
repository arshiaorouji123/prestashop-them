/* Minimal libaio.so.1: the three syscalls mysqld 5.7 needs (Debian package not reachable in the sandbox). */
#define _GNU_SOURCE
#include <errno.h>
#include <unistd.h>
#include <sys/syscall.h>
#define R(x) long r=(x); return r<0?-errno:r
long io_setup(int n,void*c){R(syscall(SYS_io_setup,n,c));}
long io_submit(void*c,long n,void*i){R(syscall(SYS_io_submit,c,n,i));}
long io_getevents_(void*c,long a,long b,void*e,void*t){R(syscall(SYS_io_getevents,c,a,b,e,t));}
__asm__(".symver io_getevents_,io_getevents@@LIBAIO_0.4");
